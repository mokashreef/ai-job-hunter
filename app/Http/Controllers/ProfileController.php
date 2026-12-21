<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Core\Queue;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ProfileService;
use App\Services\ResumeParser;
use App\Support\Countries;
use App\Support\JobTypes;
use App\Support\Skills;
use App\Support\UploadedFile;

final class ProfileController extends Controller
{
    public function edit(): void
    {
        $userId = $this->userId();
        $bundle = ProfileService::load($userId);
        $user = $this->user();
        $this->view('profile/edit', [
            'title' => __('profile.title'),
            'bundle' => $bundle,
            'user' => $user,
            'countries' => Countries::all(),
            'jobTypes' => JobTypes::options(),
            'levels' => JobTypes::levels(),
            'skillCatalog' => Skills::catalog(),
            'profile' => $bundle['profile'],
        ], 'layouts/app');
    }

    public function update(Request $request): never
    {
        $userId = $this->userId();
        $data = $this->validate($request, [
            'full_name' => 'required|min:2|max:160',
            'headline' => 'nullable|max:190',
            'email' => 'nullable|email|max:190',
            'phone' => 'nullable|max:40',
            'country' => 'nullable|max:2',
            'city' => 'nullable|max:120',
            'address' => 'nullable|max:255',
            'linkedin' => 'nullable|url|max:255',
            'github' => 'nullable|url|max:255',
            'portfolio' => 'nullable|url|max:255',
            'summary' => 'nullable|max:8000',
            'years_experience' => 'nullable|numeric',
            'expected_salary' => 'nullable|numeric',
            'salary_currency' => 'nullable|max:3',
            'remote_preference' => 'nullable|in:remote,hybrid,onsite,any',
            'availability' => 'nullable|max:80',
        ], '/profile');

        $country = strtoupper(trim((string) ($data['country'] ?? '')));
        if ($country !== '' && !array_key_exists($country, Countries::all())) {
            $country = '';
        }
        $workTypes = $this->allowedList($request->array('work_types'), array_keys(JobTypes::options()));
        $contractTypes = $this->allowedList($request->array('contract_types'), array_keys(JobTypes::options()));
        $workCountries = [];
        foreach ($request->array('work_countries') as $code) {
            $code = strtoupper(trim((string) $code));
            if (array_key_exists($code, Countries::all())) {
                $workCountries[$code] = $code;
            }
        }

        Database::update('user_profiles', [
            'full_name' => Validator::sanitizeString($data['full_name'], 160),
            'headline' => Validator::sanitizeString($data['headline'] ?? '', 190) ?: null,
            'email' => Validator::sanitizeString($data['email'] ?? '', 190) ?: null,
            'phone' => Validator::sanitizeString($data['phone'] ?? '', 40) ?: null,
            'country' => $country ?: null,
            'city' => Validator::sanitizeString($data['city'] ?? '', 120) ?: null,
            'address' => Validator::sanitizeString($data['address'] ?? '', 255) ?: null,
            'linkedin' => Validator::sanitizeString($data['linkedin'] ?? '', 255) ?: null,
            'github' => Validator::sanitizeString($data['github'] ?? '', 255) ?: null,
            'portfolio' => Validator::sanitizeString($data['portfolio'] ?? '', 255) ?: null,
            'summary' => Validator::sanitizeMultiline($data['summary'] ?? '', 8000) ?: null,
            'years_experience' => isset($data['years_experience']) && $data['years_experience'] !== '' ? (float) $data['years_experience'] : null,
            'expected_salary' => isset($data['expected_salary']) && $data['expected_salary'] !== '' ? (float) $data['expected_salary'] : null,
            'salary_currency' => strtoupper(Validator::sanitizeString($data['salary_currency'] ?? 'USD', 3)) ?: 'USD',
            'remote_preference' => (string) ($data['remote_preference'] ?? 'any'),
            'work_types' => json_encode(array_values($workTypes), JSON_UNESCAPED_UNICODE),
            'contract_types' => json_encode(array_values($contractTypes), JSON_UNESCAPED_UNICODE),
            'work_countries' => json_encode(array_values($workCountries), JSON_UNESCAPED_UNICODE),
            'availability' => Validator::sanitizeString($data['availability'] ?? '', 80) ?: null,
            'updated_at' => now(),
        ], 'user_id = ?', [$userId]);

        $this->refreshMatches($userId);
        $this->success(__('profile.saved'), '/profile');
    }

    public function importForm(): void
    {
        $this->view('profile/import', [
            'title' => __('profile.import_title'),
        ], 'layouts/app');
    }

    public function import(Request $request): never
    {
        $userId = $this->userId();
        $file = $request->file('resume');
        $maxBytes = (int) config('uploads.max_bytes', 5 * 1024 * 1024);
        $error = UploadedFile::validate($file ?? [], UploadedFile::allowedExtensions(), $maxBytes);
        if ($error !== null) {
            if ($error === 'no_file') {
                $this->fail(__('profile.import_no_file'), '/profile/import');
            }
            if ($error === 'too_large') {
                $this->fail(__('profile.import_too_large'), '/profile/import');
            }
            if ($error === 'not_uploaded') {
                $this->fail(__('profile.import_not_uploaded'), '/profile/import');
            }
            $this->fail(__('profile.import_bad_type'), '/profile/import');
        }
        $original = (string) ($file['name'] ?? 'resume');
        $extension = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));
        $dir = STORAGE_PATH . '/private/resumes/' . $userId;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            $this->fail(__('errors.generic'), '/profile/import');
        }
        $stored = 'resumes/' . $userId . '/import-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        $target = STORAGE_PATH . '/private/' . $stored;
        if (!@move_uploaded_file((string) $file['tmp_name'], $target)) {
            $this->fail(__('profile.import_upload_failed'), '/profile/import');
        }
        @chmod($target, 0640);

        $extracted = ResumeParser::extract($target, $extension);
        if (!$extracted['ok']) {
            @unlink($target);
            $message = match ((string) $extracted['error']) {
                'pdf_no_text_layer' => __('profile.import_scanned_pdf'),
                'file_too_large' => __('profile.import_too_large'),
                default => __('profile.import_unreadable'),
            };
            $this->fail($message, '/profile/import');
        }
        $parsed = ResumeParser::analyze($extracted['text']);

        $profile = ProfileService::ensure($userId);
        $update = [];
        foreach (['full_name' => 'name', 'headline' => 'headline', 'email' => 'email', 'phone' => 'phone', 'linkedin' => 'linkedin', 'github' => 'github', 'portfolio' => 'portfolio'] as $field => $parsedKey) {
            $value = trim((string) ($parsed[$parsedKey] ?? ''));
            if ($value !== '') {
                $update[$field] = Validator::sanitizeString($value, $field === 'headline' ? 190 : 255);
            }
        }
        if (!empty($parsed['summary'])) {
            $update['summary'] = Validator::sanitizeMultiline($parsed['summary'], 8000);
        }
        if ($update !== []) {
            $update['updated_at'] = now();
            Database::update('user_profiles', $update, 'user_id = ?', [$userId]);
        }

        $addedSkills = 0;
        foreach ((array) ($parsed['skills'] ?? []) as $skill) {
            $name = Skills::display((string) $skill);
            if ($name === '') {
                continue;
            }
            try {
                Database::insert('user_skills', [
                    'user_id' => $userId,
                    'name' => mb_substr($name, 0, 80),
                    'category' => 'technical',
                    'level' => 'intermediate',
                    'created_at' => now(),
                ]);
                $addedSkills++;
            } catch (\Throwable) {
                // Already in the profile.
            }
        }

        Database::insert('user_resumes', [
            'user_id' => $userId,
            'title' => mb_substr(__('profile.imported_resume') . ' — ' . ($original ?: 'resume'), 0, 190),
            'is_default' => 0,
            'source' => 'imported',
            'file_path' => $stored,
            'original_name' => mb_substr($original, 0, 255),
            'content_json' => json_encode([
                'text' => $extracted['text'],
                'parsed' => $parsed,
                'format' => $extension,
            ], JSON_UNESCAPED_UNICODE),
            'template' => 'classic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->refreshMatches($userId);
        \App\Core\Audit::log($userId, 'profile.resume_imported', 'user', $userId, ['format' => $extension, 'skills' => $addedSkills]);
        $this->success(__('profile.import_done', ['skills' => (string) $addedSkills]), '/profile');
    }

    public function export(): never
    {
        $userId = $this->userId();
        $bundle = ProfileService::load($userId);
        $data = [
            'exported_at' => gmdate('c'),
            'platform' => 'AI Job Hunter by Code Elta6ur',
            'profile' => $bundle['profile'],
            'skills' => $bundle['skills'],
            'languages' => $bundle['languages'],
            'experience' => $bundle['experiences'],
            'education' => $bundle['education'],
            'projects' => $bundle['projects'],
            'certifications' => $bundle['certifications'],
        ];
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->streamFileFromString((string) $json, 'career-profile-' . gmdate('Y-m-d') . '.json', 'application/json');
    }

    // ------------------------------------------------------------------ sections

    public function storeExperience(Request $request): never
    {
        $userId = $this->userId();
        $data = $this->validate($request, [
            'company' => 'required|max:190',
            'title' => 'required|max:190',
            'location' => 'nullable|max:190',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'description' => 'nullable|max:12000',
        ], '/profile#experience');
        $isCurrent = $request->boolean('is_current');
        Database::insert('user_experiences', [
            'user_id' => $userId,
            'company' => Validator::sanitizeString($data['company'], 190),
            'title' => Validator::sanitizeString($data['title'], 190),
            'location' => Validator::sanitizeString($data['location'] ?? '', 190) ?: null,
            'start_date' => $this->dateOrNull($data['start_date'] ?? ''),
            'end_date' => $isCurrent ? null : $this->dateOrNull($data['end_date'] ?? ''),
            'is_current' => $isCurrent ? 1 : 0,
            'description' => Validator::sanitizeMultiline($data['description'] ?? '', 12000) ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->afterSection($userId, __('profile.experience_added'));
    }

    public function updateExperience(Request $request, string $id): never
    {
        $userId = $this->userId();
        $row = $this->owned('user_experiences', (int) $id, $userId);
        $data = $this->validate($request, [
            'company' => 'required|max:190',
            'title' => 'required|max:190',
            'location' => 'nullable|max:190',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'description' => 'nullable|max:12000',
        ], '/profile#experience');
        $isCurrent = $request->boolean('is_current');
        Database::update('user_experiences', [
            'company' => Validator::sanitizeString($data['company'], 190),
            'title' => Validator::sanitizeString($data['title'], 190),
            'location' => Validator::sanitizeString($data['location'] ?? '', 190) ?: null,
            'start_date' => $this->dateOrNull($data['start_date'] ?? ''),
            'end_date' => $isCurrent ? null : $this->dateOrNull($data['end_date'] ?? ''),
            'is_current' => $isCurrent ? 1 : 0,
            'description' => Validator::sanitizeMultiline($data['description'] ?? '', 12000) ?: null,
            'updated_at' => now(),
        ], 'id = ? AND user_id = ?', [(int) $row['id'], $userId]);
        $this->afterSection($userId, __('profile.experience_updated'));
    }

    public function deleteExperience(Request $request, string $id): never
    {
        $userId = $this->userId();
        $this->owned('user_experiences', (int) $id, $userId);
        Database::delete('user_experiences', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->afterSection($userId, __('profile.deleted'));
    }

    public function storeEducation(Request $request): never
    {
        $userId = $this->userId();
        $data = $this->validate($request, [
            'institution' => 'required|max:190',
            'degree' => 'nullable|max:190',
            'field_of_study' => 'nullable|max:190',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'description' => 'nullable|max:8000',
        ], '/profile#education');
        Database::insert('user_education', [
            'user_id' => $userId,
            'institution' => Validator::sanitizeString($data['institution'], 190),
            'degree' => Validator::sanitizeString($data['degree'] ?? '', 190) ?: null,
            'field_of_study' => Validator::sanitizeString($data['field_of_study'] ?? '', 190) ?: null,
            'start_date' => $this->dateOrNull($data['start_date'] ?? ''),
            'end_date' => $this->dateOrNull($data['end_date'] ?? ''),
            'description' => Validator::sanitizeMultiline($data['description'] ?? '', 8000) ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->afterSection($userId, __('profile.education_added'));
    }

    public function updateEducation(Request $request, string $id): never
    {
        $userId = $this->userId();
        $row = $this->owned('user_education', (int) $id, $userId);
        $data = $this->validate($request, [
            'institution' => 'required|max:190',
            'degree' => 'nullable|max:190',
            'field_of_study' => 'nullable|max:190',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'description' => 'nullable|max:8000',
        ], '/profile#education');
        Database::update('user_education', [
            'institution' => Validator::sanitizeString($data['institution'], 190),
            'degree' => Validator::sanitizeString($data['degree'] ?? '', 190) ?: null,
            'field_of_study' => Validator::sanitizeString($data['field_of_study'] ?? '', 190) ?: null,
            'start_date' => $this->dateOrNull($data['start_date'] ?? ''),
            'end_date' => $this->dateOrNull($data['end_date'] ?? ''),
            'description' => Validator::sanitizeMultiline($data['description'] ?? '', 8000) ?: null,
            'updated_at' => now(),
        ], 'id = ? AND user_id = ?', [(int) $row['id'], $userId]);
        $this->afterSection($userId, __('profile.education_updated'));
    }

    public function deleteEducation(Request $request, string $id): never
    {
        $userId = $this->userId();
        $this->owned('user_education', (int) $id, $userId);
        Database::delete('user_education', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->afterSection($userId, __('profile.deleted'));
    }

    public function storeSkill(Request $request): never
    {
        $userId = $this->userId();
        $name = Skills::display(Validator::sanitizeString((string) $request->input('name', ''), 80));
        if ($name === '') {
            $this->fail(__('validation.required', ['field' => __('field.skill_name')]), '/profile#skills');
        }
        $category = (string) $request->input('category', 'technical') === 'soft' ? 'soft' : 'technical';
        $level = in_array((string) $request->input('level', 'intermediate'), ['beginner', 'intermediate', 'advanced', 'expert'], true)
            ? (string) $request->input('level', 'intermediate') : 'intermediate';
        try {
            Database::insert('user_skills', [
                'user_id' => $userId,
                'name' => $name,
                'category' => $category,
                'level' => $level,
                'years_experience' => $request->input('years_experience') !== null && $request->input('years_experience') !== '' ? (float) $request->input('years_experience') : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            $this->fail(__('profile.skill_exists'), '/profile#skills');
        }
        $this->afterSection($userId, __('profile.skill_added'));
    }

    public function updateSkill(Request $request, string $id): never
    {
        $userId = $this->userId();
        $row = $this->owned('user_skills', (int) $id, $userId);
        $name = Skills::display(Validator::sanitizeString((string) $request->input('name', (string) $row['name']), 80));
        if ($name === '') {
            $this->fail(__('validation.required', ['field' => __('field.skill_name')]), '/profile#skills');
        }
        $category = (string) $request->input('category', 'technical') === 'soft' ? 'soft' : 'technical';
        $level = in_array((string) $request->input('level', 'intermediate'), ['beginner', 'intermediate', 'advanced', 'expert'], true)
            ? (string) $request->input('level', 'intermediate') : 'intermediate';
        try {
            Database::update('user_skills', [
                'name' => $name,
                'category' => $category,
                'level' => $level,
                'years_experience' => $request->input('years_experience') !== null && $request->input('years_experience') !== '' ? (float) $request->input('years_experience') : null,
            ], 'id = ? AND user_id = ?', [(int) $row['id'], $userId]);
        } catch (\Throwable) {
            $this->fail(__('profile.skill_exists'), '/profile#skills');
        }
        $this->afterSection($userId, __('profile.skill_updated'));
    }

    public function deleteSkill(Request $request, string $id): never
    {
        $userId = $this->userId();
        $this->owned('user_skills', (int) $id, $userId);
        Database::delete('user_skills', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->afterSection($userId, __('profile.deleted'));
    }

    public function storeLanguage(Request $request): never
    {
        $userId = $this->userId();
        $language = Validator::sanitizeString((string) $request->input('language', ''), 60);
        if ($language === '') {
            $this->fail(__('validation.required', ['field' => __('field.language')]), '/profile#languages');
        }
        $proficiency = in_array((string) $request->input('proficiency', 'B1'), ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'], true)
            ? (string) $request->input('proficiency', 'B1') : 'B1';
        try {
            Database::insert('user_languages', [
                'user_id' => $userId,
                'language' => $language,
                'proficiency' => $proficiency,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            $this->fail(__('profile.language_exists'), '/profile#languages');
        }
        $this->afterSection($userId, __('profile.language_added'));
    }

    public function updateLanguage(Request $request, string $id): never
    {
        $userId = $this->userId();
        $row = $this->owned('user_languages', (int) $id, $userId);
        $language = Validator::sanitizeString((string) $request->input('language', (string) $row['language']), 60);
        if ($language === '') {
            $this->fail(__('validation.required', ['field' => __('field.language')]), '/profile#languages');
        }
        $proficiency = in_array((string) $request->input('proficiency', 'B1'), ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'], true)
            ? (string) $request->input('proficiency', 'B1') : 'B1';
        try {
            Database::update('user_languages', [
                'language' => $language,
                'proficiency' => $proficiency,
            ], 'id = ? AND user_id = ?', [(int) $row['id'], $userId]);
        } catch (\Throwable) {
            $this->fail(__('profile.language_exists'), '/profile#languages');
        }
        $this->afterSection($userId, __('profile.language_updated'));
    }

    public function deleteLanguage(Request $request, string $id): never
    {
        $userId = $this->userId();
        $this->owned('user_languages', (int) $id, $userId);
        Database::delete('user_languages', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->afterSection($userId, __('profile.deleted'));
    }

    public function storeProject(Request $request): never
    {
        $userId = $this->userId();
        $data = $this->validate($request, [
            'name' => 'required|max:190',
            'description' => 'nullable|max:8000',
            'url' => 'nullable|url|max:255',
            'tech' => 'nullable|max:500',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ], '/profile#projects');
        Database::insert('user_projects', [
            'user_id' => $userId,
            'name' => Validator::sanitizeString($data['name'], 190),
            'description' => Validator::sanitizeMultiline($data['description'] ?? '', 8000) ?: null,
            'url' => Validator::sanitizeString($data['url'] ?? '', 255) ?: null,
            'tech' => json_encode($this->techList((string) ($data['tech'] ?? '')), JSON_UNESCAPED_UNICODE),
            'start_date' => $this->dateOrNull($data['start_date'] ?? ''),
            'end_date' => $this->dateOrNull($data['end_date'] ?? ''),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->afterSection($userId, __('profile.project_added'));
    }

    public function updateProject(Request $request, string $id): never
    {
        $userId = $this->userId();
        $row = $this->owned('user_projects', (int) $id, $userId);
        $data = $this->validate($request, [
            'name' => 'required|max:190',
            'description' => 'nullable|max:8000',
            'url' => 'nullable|url|max:255',
            'tech' => 'nullable|max:500',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ], '/profile#projects');
        Database::update('user_projects', [
            'name' => Validator::sanitizeString($data['name'], 190),
            'description' => Validator::sanitizeMultiline($data['description'] ?? '', 8000) ?: null,
            'url' => Validator::sanitizeString($data['url'] ?? '', 255) ?: null,
            'tech' => json_encode($this->techList((string) ($data['tech'] ?? '')), JSON_UNESCAPED_UNICODE),
            'start_date' => $this->dateOrNull($data['start_date'] ?? ''),
            'end_date' => $this->dateOrNull($data['end_date'] ?? ''),
            'updated_at' => now(),
        ], 'id = ? AND user_id = ?', [(int) $row['id'], $userId]);
        $this->afterSection($userId, __('profile.project_updated'));
    }

    public function deleteProject(Request $request, string $id): never
    {
        $userId = $this->userId();
        $this->owned('user_projects', (int) $id, $userId);
        Database::delete('user_projects', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->afterSection($userId, __('profile.deleted'));
    }

    public function storeCertification(Request $request): never
    {
        $userId = $this->userId();
        $data = $this->validate($request, [
            'name' => 'required|max:190',
            'issuer' => 'nullable|max:190',
            'issue_date' => 'nullable|date',
            'credential_url' => 'nullable|url|max:255',
        ], '/profile#certifications');
        Database::insert('user_certifications', [
            'user_id' => $userId,
            'name' => Validator::sanitizeString($data['name'], 190),
            'issuer' => Validator::sanitizeString($data['issuer'] ?? '', 190) ?: null,
            'issue_date' => $this->dateOrNull($data['issue_date'] ?? ''),
            'credential_url' => Validator::sanitizeString($data['credential_url'] ?? '', 255) ?: null,
            'created_at' => now(),
        ]);
        $this->afterSection($userId, __('profile.certification_added'));
    }

    public function updateCertification(Request $request, string $id): never
    {
        $userId = $this->userId();
        $row = $this->owned('user_certifications', (int) $id, $userId);
        $data = $this->validate($request, [
            'name' => 'required|max:190',
            'issuer' => 'nullable|max:190',
            'issue_date' => 'nullable|date',
            'credential_url' => 'nullable|url|max:255',
        ], '/profile#certifications');
        Database::update('user_certifications', [
            'name' => Validator::sanitizeString($data['name'], 190),
            'issuer' => Validator::sanitizeString($data['issuer'] ?? '', 190) ?: null,
            'issue_date' => $this->dateOrNull($data['issue_date'] ?? ''),
            'credential_url' => Validator::sanitizeString($data['credential_url'] ?? '', 255) ?: null,
        ], 'id = ? AND user_id = ?', [(int) $row['id'], $userId]);
        $this->afterSection($userId, __('profile.certification_updated'));
    }

    public function deleteCertification(Request $request, string $id): never
    {
        $userId = $this->userId();
        $this->owned('user_certifications', (int) $id, $userId);
        Database::delete('user_certifications', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->afterSection($userId, __('profile.deleted'));
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string,mixed> */
    private function owned(string $table, int $id, int $userId): array
    {
        $row = Database::first('SELECT * FROM ' . $table . ' WHERE id = ? AND user_id = ? LIMIT 1', [$id, $userId]);
        if ($row === null) {
            abort(404);
        }
        return $row;
    }

    /** @param mixed $values @param string[] $allowed @return string[] */
    private function allowedList(array $values, array $allowed): array
    {
        $out = [];
        foreach ($values as $value) {
            $value = (string) $value;
            if (in_array($value, $allowed, true)) {
                $out[$value] = $value;
            }
        }
        return array_values($out);
    }

    /** @return string[] */
    private function techList(string $value): array
    {
        $parts = preg_split('/[,;\n]+/', $value) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = Skills::display(trim($part));
            if ($part !== '') {
                $out[$part] = $part;
            }
        }
        return array_values($out);
    }

    private function dateOrNull(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        return $ts === false ? null : gmdate('Y-m-d', $ts);
    }

    private function afterSection(int $userId, string $message): never
    {
        $this->refreshMatches($userId);
        $this->success($message, '/profile');
    }

    private function refreshMatches(int $userId): void
    {
        try {
            Queue::push('matches.recompute', ['user_id' => $userId, 'limit' => 300], 0);
        } catch (\Throwable) {
            // A queued refresh is best-effort; matches also recompute on demand.
        }
    }

    private function streamFileFromString(string $content, string $name, string $mime): never
    {
        header('Content-Type: ' . $mime . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._\-]/', '_', $name) . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        echo $content;
        exit;
    }
}
