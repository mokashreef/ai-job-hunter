<?php
declare(strict_types=1);

/**
 * AI Job Hunter test suite.
 *
 * Runs on PHP 8.2+ with pdo_sqlite, zip and mbstring. It builds the real
 * MySQL schema through the SQLite dialect converter, so the same tables,
 * constraints and queries used in production are exercised here.
 *
 *   php tests/run.php
 *   php tests/run.php --filter=eligibility
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Queue;
use App\Core\RateLimiter;
use App\Core\Schema;
use App\Core\Validator;
use App\Services\AI\AiManager;
use App\Services\AI\ProviderInterface;
use App\Services\AiContentService;
use App\Services\ApplicationService;
use App\Services\AutoApplyService;
use App\Services\Documents\DocxWriter;
use App\Services\Documents\PdfWriter;
use App\Services\EligibilityAnalyzer;
use App\Services\JobIngestionService;
use App\Services\JobSources\SourceException;
use App\Services\MatchingEngine;
use App\Services\NotificationService;
use App\Services\ResumeDocumentService;
use App\Services\ResumeParser;
use App\Services\SourceRegistry;
use App\Support\AdminApplicationFilter;
use App\Support\Countries;
use App\Support\Csv;
use App\Support\FollowUpFilter;
use App\Support\HiddenJobs;
use App\Support\Ical;
use App\Support\JobFeed;
use App\Support\JobPostingSchema;
use App\Support\JobSearchFilters;
use App\Support\JobTypes;
use App\Support\JobRelated;
use App\Support\NotificationFilter;
use App\Support\Salary;
use App\Support\Skills;
use App\Support\Theme;
use App\Support\Url;
use App\Support\UploadedFile;

final class FakeAiProvider implements ProviderInterface
{
    public function __construct(private array $response)
    {
    }

    public function chat(array $messages, array $options = []): array
    {
        return $this->response + ['ok' => false, 'content' => '', 'error' => 'fake', 'status' => 200, 'raw' => ''];
    }

    public function name(): string
    {
        return 'fake';
    }
}

// ------------------------------------------------------------------ harness

$filter = null;
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (str_starts_with($arg, '--filter=')) {
        $filter = substr($arg, 9);
    }
}

$results = ['pass' => 0, 'fail' => 0, 'skip' => 0];
$failures = [];

function test(string $name, callable $fn): void
{
    global $filter, $results, $failures;
    if ($filter !== null && !str_contains($name, $filter)) {
        $results['skip']++;
        return;
    }
    try {
        $fn();
        $results['pass']++;
        echo "  ok    {$name}\n";
    } catch (Throwable $e) {
        $results['fail']++;
        $failures[] = [$name, $e->getMessage()];
        echo "  FAIL  {$name}\n        {$e->getMessage()}\n";
    }
}

function fail(string $message): never
{
    throw new RuntimeException($message);
}

function assertTrue(mixed $value, string $message = 'Expected true'): void
{
    if ($value !== true) {
        fail($message . ' (got ' . var_export($value, true) . ')');
    }
}

function assertFalse(mixed $value, string $message = 'Expected false'): void
{
    if ($value !== false) {
        fail($message . ' (got ' . var_export($value, true) . ')');
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        fail(($message !== '' ? $message . ': ' : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assertContains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        fail(($message !== '' ? $message . ': ' : '') . 'missing "' . $needle . '"');
    }
}

function assertNotContains(string $needle, string $haystack, string $message = ''): void
{
    if (str_contains($haystack, $needle)) {
        fail(($message !== '' ? $message . ': ' : '') . 'unexpected "' . $needle . '"');
    }
}

function assertGreater(int|float $minimum, int|float $actual, string $message = ''): void
{
    if ($actual <= $minimum) {
        fail(($message !== '' ? $message . ': ' : '') . 'expected > ' . $minimum . ', got ' . $actual);
    }
}

function assertLessOrEqual(int|float $maximum, int|float $actual, string $message = ''): void
{
    if ($actual > $maximum) {
        fail(($message !== '' ? $message . ': ' : '') . 'expected <= ' . $maximum . ', got ' . $actual);
    }
}

// -------------------------------------------------------------- environment

$tmpDir = rtrim(sys_get_temp_dir(), '/\\') . '/aiih-tests-' . bin2hex(random_bytes(4));
if (!mkdir($tmpDir, 0775, true) && !is_dir($tmpDir)) {
    fwrite(STDERR, "Cannot create temporary directory\n");
    exit(1);
}

Config::set('app.env', 'testing');
Config::set('app.key', 'test-key-for-ai-job-hunter-suite');
Config::set('mail.driver', 'log');
Config::set('mail.from_email', 'no-reply@example.test');
Config::set('mail.from_name', 'AI Job Hunter Tests');
Config::set('ai.timeout', 5);
Config::set('uploads.max_bytes', 5 * 1024 * 1024);

Database::configure(['driver' => 'sqlite', 'sqlite_path' => $tmpDir . '/test.sqlite']);
$pdo = Database::connection();
Schema::migrateSqlite($pdo);
Schema::seed($pdo);

$_SESSION = [];

$passwordHash = password_hash('CandidatePass!2026', PASSWORD_DEFAULT);
$userId = Database::insert('users', [
    'name' => 'Sara Khalil',
    'email' => 'sara@example.test',
    'password_hash' => $passwordHash,
    'role' => 'user',
    'status' => 'active',
    'email_verified_at' => now(),
    'created_at' => now(),
    'updated_at' => now(),
]);
Database::insert('user_profiles', [
    'user_id' => $userId,
    'full_name' => 'Sara Khalil',
    'headline' => 'Senior Backend Engineer',
    'email' => 'sara@example.test',
    'phone' => '+970 599 123 456',
    'country' => 'PS',
    'city' => 'Gaza',
    'summary' => 'Backend engineer with 6 years of experience designing PHP and MySQL services and REST APIs.',
    'years_experience' => 6,
    'remote_preference' => 'remote',
    'expected_salary' => 60000,
    'salary_currency' => 'USD',
    'work_countries' => json_encode(['PS']),
    'work_types' => json_encode(['full_time']),
    'created_at' => now(),
    'updated_at' => now(),
]);
$skills = ['PHP', 'MySQL', 'JavaScript', 'REST APIs', 'Git', 'Docker', 'Linux'];
foreach ($skills as $skill) {
    Database::insert('user_skills', [
        'user_id' => $userId,
        'name' => $skill,
        'level' => 'advanced',
        'created_at' => now(),
    ]);
}
Database::insert('user_languages', [
    'user_id' => $userId,
    'language' => 'English',
    'proficiency' => 'C1',
    'created_at' => now(),
]);
Database::insert('user_education', [
    'user_id' => $userId,
    'institution' => 'Islamic University of Gaza',
    'degree' => 'BSc',
    'field_of_study' => 'Computer Science',
    'start_date' => '2015-09-01',
    'end_date' => '2019-06-30',
    'created_at' => now(),
]);
Database::insert('user_experiences', [
    'user_id' => $userId,
    'title' => 'Senior Backend Engineer',
    'company' => 'Gaza Tech',
    'start_date' => '2021-01-01',
    'is_current' => 1,
    'description' => 'Built PHP payment APIs and led a small team.',
    'created_at' => now(),
]);

$profileBundle = static function () use ($userId): array {
    return [
        'profile' => Database::first('SELECT * FROM user_profiles WHERE user_id = ?', [$userId]) ?? [],
        'skills' => Database::select('SELECT * FROM user_skills WHERE user_id = ?', [$userId]),
        'experiences' => Database::select('SELECT * FROM user_experiences WHERE user_id = ?', [$userId]),
        'education' => Database::select('SELECT * FROM user_education WHERE user_id = ?', [$userId]),
        'languages' => Database::select('SELECT * FROM user_languages WHERE user_id = ?', [$userId]),
        'projects' => [],
        'certifications' => [],
    ];
};

$makeJob = static function (array $overrides = []) use ($userId): int {
    static $sequence = 0;
    $sequence++;
    $title = (string) ($overrides['title'] ?? ('Backend Engineer ' . $sequence));
    $company = (string) ($overrides['company'] ?? ('Acme ' . $sequence));
    $url = (string) ($overrides['original_url'] ?? ('https://example.test/jobs/' . $sequence));
    return Database::insert('jobs', array_merge([
        'external_id' => 'test-' . $sequence,
        'source_id' => null,
        'title' => $title,
        'company' => $company,
        'description' => 'Build reliable backend services. Remote friendly.',
        'requirements' => '3+ years of experience with PHP and MySQL.',
        'location' => 'Remote',
        'country' => null,
        'is_remote' => 'remote',
        'employment_type' => 'full_time',
        'experience_level' => 'mid',
        'required_skills' => json_encode(['PHP', 'MySQL']),
        'tags' => '[]',
        'original_url' => $url,
        'application_url' => $url,
        'application_method' => 'external',
        'application_email' => null,
        'status' => 'active',
        'fingerprint' => hash('sha256', 'job|' . $sequence . '|' . $title),
        'collected_at' => now(),
        'last_verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
};

$makeApplication = static function (int $jobId, array $overrides = []) use ($userId): int {
    return Database::insert('applications', array_merge([
        'user_id' => $userId,
        'job_id' => $jobId,
        'status' => 'saved',
        'method' => 'email',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
};

echo "\nAI Job Hunter — test suite\n";
echo "PHP " . PHP_VERSION . " · SQLite " . $pdo->query('SELECT sqlite_version()')->fetchColumn() . "\n\n";

// --------------------------------------------------------------- data layer

test('schema builds 34 tables and seeds sources/providers', function (): void {
    $tables = (int) Database::connection()->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
    assertSame(34, $tables, 'table count');
    assertSame(8, Database::count('job_sources'), 'job sources');
    assertSame(7, Database::count('ai_providers'), 'ai providers');
    assertSame(0, Database::count('jobs'), 'jobs start empty');
});

test('prepared statements neutralise SQL injection in inputs', function (): void {
    $value = "Robert'); DROP TABLE users; --";
    Database::execute('UPDATE users SET last_login_ip = ? WHERE id = 1', [$value]);
    assertSame($value, Database::value('SELECT last_login_ip FROM users WHERE id = 1'));
    assertTrue(Database::tableExists('users'), 'users table must still exist');
});

test('database: a refused MySQL connection is retried and leaves no stale handle', function () use ($tmpDir): void {
    Database::configure([
        'driver'   => 'mysql',
        'host'     => '127.0.0.1',
        'port'     => 1,
        'database' => 'unreachable',
        'username' => 'nobody',
        'password' => 'nothing',
        'charset'  => 'utf8mb4',
    ]);
    $started = microtime(true);
    $failed = false;
    try {
        Database::connection();
    } catch (\PDOException $e) {
        $failed = true;
    }
    $elapsed = microtime(true) - $started;
    assertTrue($failed, 'unreachable MySQL must raise PDOException');
    assertTrue($elapsed >= 0.6, 'transient connection errors must be retried with backoff');

    Database::configure(['driver' => 'sqlite', 'sqlite_path' => $tmpDir . '/test.sqlite']);
    assertSame('sqlite', Database::driver(), 'driver recovers after a failed connection');
    assertSame(1, (int) Database::value('SELECT 1'), 'database remains usable after failure');
});

// ----------------------------------------------------------------- validator

test('validator enforces required, email and length rules', function (): void {
    $errors = Validator::validate(['email' => 'not-an-email', 'name' => 'X'], [
        'email' => 'required|email',
        'name' => 'required|min:2',
        'password' => 'required',
    ]);
    assertTrue(isset($errors['email']), 'invalid email must fail');
    assertTrue(isset($errors['name']), 'short name must fail');
    assertTrue(isset($errors['password']), 'missing password must fail');

    $valid = Validator::validate(['email' => 'user@example.com', 'name' => 'Sara'], [
        'email' => 'required|email',
        'name' => 'required|min:2',
        'nickname' => 'nullable|max:20',
    ]);
    assertSame([], $valid);

    // Array-shaped input must be a validation error, not a PHP warning.
    $arrayErrors = Validator::validate(['email' => ['a@example.com']], ['email' => 'required|email']);
    assertTrue(isset($arrayErrors['email']), 'array email must fail validation');
    assertTrue(Validator::password(['StrongPass!2026']) !== null, 'array password must fail');

    // Non-web schemes are not valid URLs for profile/application links.
    assertTrue(isset(Validator::validate(['url' => 'javascript://alert(1)'], ['url' => 'url'])['url']));
    assertTrue(isset(Validator::validate(['url' => 'data://text/html;base64,PHNjcmlwdD4='], ['url' => 'url'])['url']));
    assertSame([], Validator::validate(['url' => 'https://example.com/jobs/1'], ['url' => 'url']));
});

test('password policy requires 10+ chars with a letter and a digit', function (): void {
    assertTrue(Validator::password('short1') !== null, 'short password must fail');
    assertTrue(Validator::password('alllettersbutnodigits') !== null, 'letter-only password must fail');
    assertSame(null, Validator::password('StrongPass!2026'));
});

test('sanitizeString trims control bytes and caps length', function (): void {
    assertSame('Hello', Validator::sanitizeString("  Hello\0\r  "));
    assertSame(5, mb_strlen(Validator::sanitizeString('abcdefghij', 5)));
});

test('CSRF token round-trip accepts only the session token', function (): void {
    $_SESSION = [];
    $token = Csrf::token();
    assertSame(64, strlen($token));
    assertTrue(Csrf::check($token));
    assertFalse(Csrf::check(str_repeat('a', 64)));
    assertFalse(Csrf::check(null));
});

test('local redirect validation rejects protocol-relative, backslash and control-character bypasses', function (): void {
    assertSame('/jobs?q=php&page=2', Url::safeLocalPath('/jobs?q=php&page=2', '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath('', '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath('https://evil.test/phish', '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath('//evil.test/phish', '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath('/\\evil.test', '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath('/%5cevil.test', '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath('/%2fevil.test', '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath("/jobs\r\nLocation: https://evil.test", '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath('/jobs%0d%0aLocation:%20https://evil.test', '/dashboard'));
    assertSame('/dashboard', Url::safeLocalPath('dashboard', '/dashboard'));
    assertSame('/', Url::safeLocalPath('', 'https://evil.test'));

    assertSame(
        'https://aijob.code-elta6ur.net/jobs',
        Url::sameOrigin('https://aijob.code-elta6ur.net/jobs', 'aijob.code-elta6ur.net')
    );
    assertSame(null, Url::sameOrigin('https://evil.test/jobs', 'aijob.code-elta6ur.net'));
    assertSame(null, Url::sameOrigin('javascript:alert(1)', 'aijob.code-elta6ur.net'));
    assertSame(null, Url::sameOrigin('https://aijob.code-elta6ur.net:8443/jobs', 'aijob.code-elta6ur.net', 443));
});

// --------------------------------------------------------------- eligibility

test('eligibility: worldwide remote role is eligible', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Fully remote. Work from anywhere in the world.',
        'is_remote' => 'remote',
        'eligibility_json' => json_encode(['restriction_names' => ['Worldwide']]),
    ], 'PS', ['PS']);
    assertSame('eligible', $result['status']);
    assertTrue($result['worldwide']);
});

test('eligibility: US-only restriction is ineligible for a Palestine-based candidate', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Applicants must be based in the United States.',
        'is_remote' => 'remote',
    ], 'PS', ['PS']);
    assertSame('ineligible', $result['status']);
    assertTrue(in_array('US', $result['allowed'], true), 'US should be the allowed country');
});

test('eligibility: structured ISO country restriction is enforced', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Remote backend role.',
        'is_remote' => 'remote',
        'eligibility_json' => json_encode(['restriction_names' => ['US']]),
    ], 'PS', ['PS']);
    assertSame('ineligible', $result['status']);
    assertSame('employer_restrictions', $result['source']);
    assertSame('high', $result['confidence']);
    assertTrue(in_array('US', $result['allowed'], true), 'US should be in allowed');
});

test('eligibility: structured "USA Only" restriction is resolved', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Remote backend role.',
        'is_remote' => 'remote',
        'eligibility_json' => json_encode(['restriction_names' => ['USA Only']]),
    ], 'PS', ['PS']);
    assertSame('ineligible', $result['status']);
    assertSame('employer_restrictions', $result['source']);
    assertTrue(in_array('US', $result['allowed'], true), 'USA Only should resolve to US');
});

test('eligibility: structured "US Only" accepts a US candidate', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Remote backend role.',
        'is_remote' => 'remote',
        'eligibility_json' => json_encode(['restriction_names' => ['US Only']]),
    ], 'US', ['US']);
    assertSame('eligible', $result['status']);
    assertSame('high', $result['confidence']);
    assertTrue(in_array('US', $result['allowed'], true));
});

test('eligibility: structured "EU Only" restriction resolves the EU scope', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Remote backend role.',
        'is_remote' => 'remote',
        'eligibility_json' => json_encode(['restriction_names' => ['EU Only']]),
    ], 'PS', ['PS']);
    assertSame('ineligible', $result['status']);
    assertTrue(in_array('EU', $result['scopes'], true));
    assertTrue(in_array('DE', $result['allowed'], true));
});

test('countries: codeFromName accepts ISO codes, names and aliases', function (): void {
    assertSame('US', Countries::codeFromName('US'));
    assertSame('US', Countries::codeFromName('us'));
    assertSame('DE', Countries::codeFromName('DE'));
    assertSame('DE', Countries::codeFromName('Germany'));
    assertSame('SA', Countries::codeFromName('KSA'));
    assertSame(null, Countries::codeFromName('Atlantis'));
});

test('job types and titles match aliases on word boundaries only', function (): void {
    assertSame('senior', JobTypes::normalizeLevel('Senior Internal Auditor'));
    assertSame('unknown', JobTypes::normalizeLevel('Internal Tools Engineer'));
    assertSame('lead', JobTypes::normalizeLevel('International Sales Manager'));
    assertSame('internship', JobTypes::normalizeLevel('Software Engineering Intern'));
    assertSame('internship', JobTypes::normalizeLevel('Summer Internship'));
    assertSame('junior', JobTypes::normalizeLevel('Jr. Developer'));
    assertSame('senior', JobTypes::normalizeLevel('Sr. Software Engineer'));
    assertSame('full_time', JobTypes::normalize('Full-Time'));
    assertSame('full_time', JobTypes::normalize('full_time'));
    assertSame('part_time', JobTypes::normalize('Part Time'));
    assertSame('part_time', JobTypes::normalize('part_time'));
    assertSame('freelance', JobTypes::normalize('Independent Contractor'));
    assertSame('contract', JobTypes::normalize('Contractor'));
    assertSame('contract', JobTypes::normalize('B2B Contract'));
    assertSame('internship', JobTypes::normalize('International Internship Program'));
});

test('eligibility: MENA restriction accepts the candidate country', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Remote within MENA.',
        'is_remote' => 'remote',
        'eligibility_json' => json_encode(['restriction_names' => ['MENA']]),
    ], 'PS', ['PS']);
    assertSame('eligible', $result['status']);
    assertTrue(in_array('MENA', $result['scopes'], true));
});

test('eligibility: resolves full country names for candidate and job locations', function (): void {
    $local = EligibilityAnalyzer::analyze([
        'title' => 'Onsite Engineer',
        'is_remote' => 'onsite',
        'country' => 'PS',
    ], 'Palestine');
    assertSame('eligible', $local['status']);

    $localByName = EligibilityAnalyzer::analyze([
        'title' => 'Onsite Engineer',
        'is_remote' => 'onsite',
        'country' => 'Palestine',
    ], 'PS');
    assertSame('eligible', $localByName['status']);

    $panamaOnly = EligibilityAnalyzer::analyze([
        'title' => 'Remote Engineer',
        'is_remote' => 'remote',
        'eligibility_json' => json_encode(['restriction_names' => ['Panama']]),
    ], 'Palestine');
    assertSame('ineligible', $panamaOnly['status']);

    $usWorkName = EligibilityAnalyzer::analyze([
        'title' => 'Remote Engineer',
        'is_remote' => 'remote',
        'eligibility_json' => json_encode(['restriction_names' => ['US Only']]),
    ], 'PS', ['United States']);
    assertSame('eligible', $usWorkName['status']);
});

test('eligibility: no restriction data on a remote role stays unknown', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'A remote backend role.',
        'is_remote' => 'remote',
        'country' => null,
    ], 'PS', ['PS']);
    assertSame('unknown', $result['status']);
});

test('eligibility: onsite role in another country is ineligible', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Join our Berlin office.',
        'is_remote' => 'onsite',
        'country' => 'DE',
        'location' => 'Berlin, Germany',
    ], 'PS', ['PS']);
    assertSame('ineligible', $result['status']);
});

test('eligibility: missing profile country yields unknown, never eligible', function (): void {
    $result = EligibilityAnalyzer::analyze([
        'description' => 'Applicants must be based in the United States.',
        'is_remote' => 'remote',
    ], null, []);
    assertSame('unknown', $result['status']);
    assertContains('eligibility.reason_profile_country_missing', json_encode($result['reasons']));
});

// ------------------------------------------------------------------ matching

test('matching returns an explainable 9-category breakdown', function () use ($profileBundle, $makeJob): void {
    $bundle = $profileBundle();
    $job = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob([
        'title' => 'Senior PHP Engineer',
        'company' => 'Match Co',
        'description' => 'Remote role. 5+ years of experience. Bachelor degree preferred.',
        'required_skills' => json_encode(['PHP', 'MySQL', 'REST APIs', 'Git', 'Docker']),
        'experience_level' => 'senior',
        'salary_min' => 70000,
        'salary_max' => 90000,
        'salary_currency' => 'USD',
    ])]) ?? [];
    $match = MatchingEngine::compute($job, $bundle['profile'], $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education'], ['status' => 'eligible', 'reasons' => []]);

    assertSame(9, count($match['breakdown']), 'breakdown categories');
    $total = 0.0;
    foreach ($match['breakdown'] as $row) {
        $total += (float) $row['earned'];
        assertTrue(isset($row['key'], $row['label'], $row['max'], $row['detail']), 'breakdown row shape');
    }
    assertSame((int) round($total), $match['score'], 'score equals earned total');
    assertGreater(60, $match['score'], 'strong candidate should score above 60');
    assertTrue($match['strengths'] !== [], 'strengths must be explained');
    assertSame([], array_values(array_diff($match['matched_skills'], ['PHP', 'MySQL', 'REST APIs', 'Git', 'Docker'])));
});

test('matching caps ineligible roles at 35', function () use ($profileBundle, $makeJob): void {
    $bundle = $profileBundle();
    $job = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob(['required_skills' => json_encode(['PHP'])])]) ?? [];
    $match = MatchingEngine::compute($job, $bundle['profile'], $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education'], ['status' => 'ineligible', 'reasons' => [['key' => 'eligibility.reason_excluded']]]);
    assertLessOrEqual(35, $match['score'], 'ineligible score cap');
    assertTrue($match['disqualifiers'] !== [], 'disqualifiers explained');
});

test('matching never exceeds 92 when eligibility is unknown', function () use ($profileBundle, $makeJob): void {
    $bundle = $profileBundle();
    $job = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob(['required_skills' => json_encode(['PHP'])])]) ?? [];
    $match = MatchingEngine::compute($job, $bundle['profile'], $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education'], ['status' => 'unknown', 'reasons' => []]);
    assertLessOrEqual(92, $match['score'], 'unknown eligibility cap');
});

test('matching resolves profile work countries without a precomputed eligibility result', function () use ($profileBundle, $makeJob): void {
    $bundle = $profileBundle();
    $bundle['profile']['work_countries'] = json_encode(['Palestine', 'United States']);
    $job = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob([
        'title' => 'PHP Engineer',
        'description' => 'Remote role open worldwide.',
        'required_skills' => json_encode(['PHP']),
        'eligibility_json' => json_encode(['restriction_names' => ['Worldwide']]),
    ])]) ?? [];
    $match = MatchingEngine::compute($job, $bundle['profile'], $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education']);

    assertSame('eligible', $match['eligibility']['status']);

    $usOnly = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob([
        'title' => 'Onsite Engineer',
        'description' => 'Onsite role in New York.',
        'location' => 'New York, US',
        'country' => 'United States',
        'is_remote' => 'onsite',
        'required_skills' => json_encode(['PHP']),
        'eligibility_json' => json_encode(['restriction_names' => ['US Only']]),
    ])]) ?? [];
    $usProfile = $bundle['profile'];
    $usProfile['country'] = 'US';
    $matchUs = MatchingEngine::compute($usOnly, $usProfile, $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education']);
    assertSame('eligible', $matchUs['eligibility']['status']);

    $palestineProfile = $bundle['profile'];
    $palestineProfile['country'] = 'PS';
    $palestineProfile['work_countries'] = json_encode(['Palestine']);
    $matchPalestine = MatchingEngine::compute($usOnly, $palestineProfile, $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education']);
    assertSame('ineligible', $matchPalestine['eligibility']['status']);
});


// ---------------------------------------------------------------- salary period

test('matching normalizes salary periods before comparing expected salary', function () use ($profileBundle, $makeJob): void {
    $bundle = $profileBundle();
    $bundle['profile']['expected_salary'] = 90000;
    $bundle['profile']['salary_currency'] = 'USD';

    $hourly = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob([
        'title' => 'Hourly PHP Engineer',
        'required_skills' => json_encode(['PHP']),
        'salary_min' => 40,
        'salary_max' => 45,
        'salary_currency' => 'USD',
        'salary_period' => 'hour',
    ])]) ?? [];
    $hourlyMatch = MatchingEngine::compute($hourly, $bundle['profile'], $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education'], ['status' => 'eligible', 'reasons' => []]);
    $salaryRow = null;
    foreach ($hourlyMatch['breakdown'] as $row) {
        if (($row['key'] ?? '') === 'salary') { $salaryRow = $row; break; }
    }
    assertTrue($salaryRow !== null, 'salary row present');
    assertSame(4.0, (float) $salaryRow['earned'], 'hourly $45 should meet $90k annual expectation');
    assertSame('match.detail_salary', $salaryRow['detail']['key'] ?? '');

    $monthly = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob([
        'title' => 'Monthly PHP Engineer',
        'required_skills' => json_encode(['PHP']),
        'salary_min' => 8000,
        'salary_max' => 9000,
        'salary_currency' => 'USD',
        'salary_period' => 'month',
    ])]) ?? [];
    $monthlyMatch = MatchingEngine::compute($monthly, $bundle['profile'], $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education'], ['status' => 'eligible', 'reasons' => []]);
    foreach ($monthlyMatch['breakdown'] as $row) {
        if (($row['key'] ?? '') === 'salary') { $salaryRow = $row; break; }
    }
    assertSame(4.0, (float) $salaryRow['earned'], 'monthly $9000 should meet $90k annual expectation');

    $lowHourly = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob([
        'title' => 'Low Hourly PHP Engineer',
        'required_skills' => json_encode(['PHP']),
        'salary_min' => 15,
        'salary_max' => 20,
        'salary_currency' => 'USD',
        'salary_period' => 'hour',
    ])]) ?? [];
    $lowMatch = MatchingEngine::compute($lowHourly, $bundle['profile'], $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education'], ['status' => 'eligible', 'reasons' => []]);
    foreach ($lowMatch['breakdown'] as $row) {
        if (($row['key'] ?? '') === 'salary') { $salaryRow = $row; break; }
    }
    assertSame(0.5, (float) $salaryRow['earned'], 'hourly $20 should not meet $90k annual expectation');
    $hasSalaryDq = false;
    foreach ($lowMatch['disqualifiers'] as $dq) {
        if (($dq['key'] ?? '') === 'match.dq_salary') { $hasSalaryDq = true; }
    }
    assertTrue($hasSalaryDq, 'low normalized salary should add salary disqualifier');

    $yearly = Database::first('SELECT * FROM jobs WHERE id = ?', [$makeJob([
        'title' => 'Yearly PHP Engineer',
        'required_skills' => json_encode(['PHP']),
        'salary_min' => 90000,
        'salary_max' => 110000,
        'salary_currency' => 'USD',
        'salary_period' => 'year',
    ])]) ?? [];
    $yearlyMatch = MatchingEngine::compute($yearly, $bundle['profile'], $bundle['skills'], $bundle['languages'], $bundle['experiences'], $bundle['education'], ['status' => 'eligible', 'reasons' => []]);
    foreach ($yearlyMatch['breakdown'] as $row) {
        if (($row['key'] ?? '') === 'salary') { $salaryRow = $row; break; }
    }
    assertSame(4.0, (float) $salaryRow['earned'], 'explicit yearly period should still compare as annual');
});

// ---------------------------------------------------------------- ingestion

test('fingerprints deduplicate case and punctuation variants', function (): void {
    $a = JobIngestionService::fingerprint('Acme, Inc.', 'Senior PHP Developer', 'Remote — EU');
    $b = JobIngestionService::fingerprint('ACME INC', 'senior php developer', 'remote eu');
    assertSame($a, $b);
});

test('tracking parameters are stripped from job URLs', function (): void {
    $clean = JobIngestionService::normalizeUrl('https://example.com/jobs/1?utm_source=x&utm_medium=y&ref=abc&id=7');
    assertNotContains('utm_source', $clean);
    assertContains('id=7', $clean);
});

test('re-ingesting the same job updates instead of duplicating', function (): void {
    $source = Database::first('SELECT * FROM job_sources WHERE slug = ?', ['remotive']) ?? [];
    $job = [
        'external_id' => 'ingest-1',
        'title' => 'Backend Engineer',
        'company' => 'Dedupe Ltd',
        'description' => 'PHP role',
        'location' => 'Remote',
        'original_url' => 'https://example.com/jobs/ingest-1',
        'application_method' => 'external',
        'required_skills' => ['PHP'],
    ];
    assertSame('inserted', JobIngestionService::save($source, $job));
    $job['title'] = 'BACKEND ENGINEER';
    $job['description'] = 'Updated PHP role';
    assertSame('updated', JobIngestionService::save($source, $job));
    assertSame(1, Database::count('jobs', 'company = ?', ['Dedupe Ltd']), 'no duplicate row');
});

test('re-ingesting a renamed job rotates its fingerprint instead of hijacking another listing', function (): void {
    $source = Database::first('SELECT * FROM job_sources WHERE slug = ?', ['remotive']) ?? [];
    $job = [
        'external_id' => 'ingest-fp-1',
        'title' => 'Platform Engineer',
        'company' => 'Fingerprint Ltd',
        'description' => 'PHP role',
        'location' => 'Remote',
        'original_url' => 'https://example.com/jobs/fp-1',
        'application_method' => 'external',
        'required_skills' => ['PHP'],
    ];
    assertSame('inserted', JobIngestionService::save($source, $job));
    $oldFingerprint = JobIngestionService::fingerprint('Fingerprint Ltd', 'Platform Engineer', 'Remote');
    $newFingerprint = JobIngestionService::fingerprint('Fingerprint Ltd', 'Staff Platform Engineer', 'Remote');
    assertSame($oldFingerprint, (string) Database::value('SELECT fingerprint FROM jobs WHERE external_id = ?', ['ingest-fp-1']));

    $job['title'] = 'Staff Platform Engineer';
    assertSame('updated', JobIngestionService::save($source, $job));
    assertSame($newFingerprint, (string) Database::value('SELECT fingerprint FROM jobs WHERE external_id = ?', ['ingest-fp-1']));

    // A different listing that happens to reuse the old title must not be
    // matched to the renamed row by its stale fingerprint.
    $other = $job;
    $other['external_id'] = 'ingest-fp-2';
    $other['title'] = 'Platform Engineer';
    $other['original_url'] = 'https://example.com/jobs/fp-2';
    assertSame('inserted', JobIngestionService::save($source, $other));
    assertSame(2, Database::count('jobs', 'company = ?', ['Fingerprint Ltd']));
    assertSame('Staff Platform Engineer', (string) Database::value('SELECT title FROM jobs WHERE external_id = ?', ['ingest-fp-1']));
});

test('all eight source adapters implement the interface and validate jobs', function (): void {
    $adapters = SourceRegistry::available();
    assertSame(8, count($adapters));
    foreach ($adapters as $adapterName) {
        $adapter = SourceRegistry::make($adapterName);
        assertTrue($adapter instanceof \App\Services\JobSources\JobSourceInterface);
        assertFalse($adapter->validateJob(['title' => 'Role', 'company' => 'Co', 'original_url' => '']), 'invalid URL rejected');
    }
    $lever = SourceRegistry::make('LeverAdapter', 'lever');
    assertTrue($lever instanceof \App\Services\JobSources\JobSourceInterface);
    assertTrue(SourceRegistry::make('JobicyAdapter', 'jobicy') instanceof \App\Services\JobSources\JobSourceInterface);
    assertTrue(SourceRegistry::make('RssAdapter', 'rss') instanceof \App\Services\JobSources\JobSourceInterface);
});

test('Jobicy adapter normalizes salary, location restrictions and employment type', function (): void {
    $adapter = SourceRegistry::make('JobicyAdapter', 'jobicy');
    $job = $adapter->normalizeJob([
        'id' => 771,
        'url' => 'https://jobicy.com/jobs/771-senior-php-engineer',
        'jobTitle' => 'Senior PHP Engineer',
        'companyName' => 'Jobicy Fixture Ltd',
        'jobDescription' => '<p>Build PHP services. Send CV to jobs@jobicyfixture.test</p>',
        'jobGeo' => 'USA Only',
        'jobType' => ['full-time'],
        'jobLevel' => 'Senior',
        'jobIndustry' => ['Developer', 'PHP'],
        'pubDate' => '2026-12-01 10:00:00',
        'annualSalaryMin' => 90000,
        'annualSalaryMax' => 120000,
        'salaryCurrency' => 'usd',
        'salaryPeriod' => 'yearly',
    ]);
    assertTrue($job !== null, 'valid Jobicy job normalized');
    assertSame('Senior PHP Engineer', $job['title']);
    assertSame('Jobicy Fixture Ltd', $job['company']);
    assertSame('771', $job['external_id']);
    assertSame('remote', $job['is_remote']);
    assertSame('full_time', $job['employment_type']);
    assertSame('senior', $job['experience_level']);
    assertSame('US', $job['country']);
    assertSame(90000.0, $job['salary_min']);
    assertSame(120000.0, $job['salary_max']);
    assertSame('USD', $job['salary_currency']);
    assertSame('yearly', $job['salary_period']);
    assertContains('restriction_names', (string) $job['eligibility_json']);
    assertSame(null, $adapter->normalizeJob(['jobTitle' => 'No URL', 'companyName' => 'Co']));
});

test('RSS adapter parses RSS and Atom feeds safely and normalizes items', function (): void {
    $rss = '<?xml version="1.0"?><rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/">'
        . '<channel><title>Jobs</title>'
        . '<item><title>Acme Corp: Backend Engineer</title><link>https://example.test/jobs/1</link>'
        . '<guid>job-1</guid><pubDate>Mon, 01 Dec 2026 10:00:00 GMT</pubDate>'
        . '<category>PHP</category><category>Backend</category><region>EU Only</region>'
        . '<description><![CDATA[Short text]]></description>'
        . '<content:encoded><![CDATA[<p>Full PHP role</p>]]></content:encoded></item>'
        . '</channel></rss>';
    $items = \App\Services\JobSources\RssAdapter::parseFeed($rss);
    assertSame(1, count($items), 'one RSS item parsed');
    assertSame('job-1', $items[0]['guid']);
    assertSame('EU Only', $items[0]['region']);
    assertSame(['PHP', 'Backend'], $items[0]['category']);
    assertContains('Full PHP role', $items[0]['description']);

    $adapter = SourceRegistry::make('RssAdapter', 'rss');
    $job = $adapter->normalizeJob($items[0]);
    assertTrue($job !== null, 'RSS item normalized');
    assertSame('Backend Engineer', $job['title']);
    assertSame('Acme Corp', $job['company']);
    assertSame('remote', $job['is_remote']);
    assertSame('EU Only', $job['location_scope']);
    assertSame('PHP', $job['tags'][0]);

    $atom = '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title>Jobs</title>'
        . '<entry><title>Atom Co: QA Engineer</title><id>atom-1</id>'
        . '<link rel="alternate" href="https://example.test/jobs/atom-1"/>'
        . '<updated>2026-12-01T10:00:00Z</updated><summary>QA role</summary></entry></feed>';
    $atomItems = \App\Services\JobSources\RssAdapter::parseFeed($atom);
    assertSame(1, count($atomItems), 'one Atom entry parsed');
    assertSame('atom-1', $atomItems[0]['guid']);
    assertSame('https://example.test/jobs/atom-1', $atomItems[0]['link']);
    $atomJob = $adapter->normalizeJob($atomItems[0]);
    assertTrue($atomJob !== null);
    assertSame('QA Engineer', $atomJob['title']);
    assertSame('Atom Co', $atomJob['company']);

    assertSame([], \App\Services\JobSources\RssAdapter::parseFeed('<not-xml'), 'malformed feed yields no rows');
    try {
        $adapter->fetchJobs([]);
        fail('Expected SourceException');
    } catch (SourceException $e) {
        assertContains('No valid RSS feed URL configured', $e->getMessage());
    }
    assertSame(null, $adapter->normalizeJob(['title' => 'Bad link', 'link' => 'not-a-url']));
});

test('salary ranges share the unit suffix written on either bound', function (): void {
    $adapter = SourceRegistry::make('RemotiveAdapter', 'remotive');
    $base = [
        'id' => 9001,
        'url' => 'https://remotive.com/remote-jobs/qa/salary-fixture',
        'title' => 'Senior PHP Engineer',
        'company_name' => 'Salary Fixture Ltd',
        'description' => 'Build PHP services.',
        'candidate_required_location' => 'Worldwide',
    ];

    $cases = [
        '$80-100k' => [80000.0, 100000.0, 'USD'],
        '$90-120K' => [90000.0, 120000.0, 'USD'],
        '80k-100' => [80000.0, 100000.0, null],
        '€50k–€70k' => [50000.0, 70000.0, 'EUR'],
    ];

    foreach ($cases as $salary => [$min, $max, $currency]) {
        $job = $adapter->normalizeJob($base + ['salary' => $salary]);
        assertTrue($job !== null);
        assertSame($min, $job['salary_min'], $salary . ' min');
        assertSame($max, $job['salary_max'], $salary . ' max');
        assertSame($currency, $job['salary_currency'], $salary . ' currency');
    }
});

test('Greenhouse refuses to run without configured boards', function (): void {
    $adapter = SourceRegistry::make('GreenhouseAdapter', 'greenhouse');
    try {
        $adapter->fetchJobs([]);
        fail('Expected SourceException');
    } catch (SourceException $e) {
        assertContains('No Greenhouse boards configured', $e->getMessage());
    }
});

// -------------------------------------------------------------- resume tools

test('resume text parser extracts contact details, skills and sections', function (): void {
    $text = (string) file_get_contents(__DIR__ . '/fixtures/resume.txt');
    $parsed = ResumeParser::analyze($text);
    assertSame('Sara Khalil', $parsed['name']);
    assertSame('sara.khalil@gmail.com', $parsed['email']);
    assertContains('linkedin.com/in/sara-khalil', (string) $parsed['linkedin']);
    assertTrue(in_array('PHP', $parsed['skills'], true), 'PHP skill detected');
    assertTrue(in_array('PostgreSQL', $parsed['skills'], true), 'PostgreSQL skill detected');
    assertContains('6 years', $parsed['summary']);
    assertTrue(in_array('experience', $parsed['sections'], true), 'experience section detected');
    assertTrue(in_array('education', $parsed['sections'], true), 'education section detected');
});

test('resume parser recognises Arabic section headings', function (): void {
    $text = "محمد أبو خشريف\nمهندس برمجيات\nGaza, PS\nmohammad@example.test\n\n"
        . "الملخص\nمهندس برمجيات بخبرة ست سنوات في PHP و MySQL وبناء واجهات برمجة التطبيقات.\n\n"
        . "الخبرات العملية\nمهندس أول — شركة غزة التقنية\nبناء واجهات برمجة التطبيقات وقيادة فريق صغير.\n\n"
        . "التعليم\nبكالوريوس علوم حاسوب — الجامعة الإسلامية في غزة\n\n"
        . "المهارات\nPHP, MySQL, Docker, Git\n\n"
        . "اللغات\nالعربية (اللغة الأم), الإنجليزية (C1)";
    $parsed = ResumeParser::analyze($text);
    assertSame('محمد أبو خشريف', $parsed['name']);
    assertSame('mohammad@example.test', $parsed['email']);
    assertTrue(in_array('summary', $parsed['sections'], true), 'Arabic summary heading detected');
    assertTrue(in_array('experience', $parsed['sections'], true), 'Arabic experience heading detected');
    assertTrue(in_array('education', $parsed['sections'], true), 'Arabic education heading detected');
    assertTrue(in_array('skills', $parsed['sections'], true), 'Arabic skills heading detected');
    assertTrue(in_array('languages', $parsed['sections'], true), 'Arabic languages heading detected');
    assertContains('بخبرة ست سنوات', $parsed['summary']);
    assertContains('بناء واجهات برمجة التطبيقات', $parsed['experience_text']);
    assertContains('الجامعة الإسلامية', $parsed['education_text']);
    assertTrue(in_array('PHP', $parsed['skills'], true), 'PHP skill detected in Arabic resume');
});

test('resume file extraction accepts TXT and rejects empty/oversized files', function () use ($tmpDir): void {
    $txt = ResumeParser::extract(__DIR__ . '/fixtures/resume.txt', 'txt');
    assertTrue($txt['ok']);
    assertSame('txt', $txt['format']);

    $empty = $tmpDir . '/empty.txt';
    file_put_contents($empty, '');
    $failed = ResumeParser::extract($empty, 'txt');
    assertFalse($failed['ok']);
    assertSame('empty_file', $failed['error']);
});

test('PDF writer produces a valid dependency-free PDF and refuses Arabic', function (): void {
    $writer = new PdfWriter('Sara Khalil — CV');
    $writer->title('Sara Khalil');
    $writer->heading('Experience');
    $writer->text('Senior Backend Engineer at Gaza Tech (2021 - Present)');
    $writer->bullets(['Built PHP payment APIs', 'Led a team of four engineers']);
    $pdf = $writer->build();
    assertSame('%PDF', substr($pdf, 0, 4));
    assertContains('%%EOF', substr($pdf, -32));
    assertTrue(PdfWriter::supports('Latin text with accents: é è ü'));
    assertFalse(PdfWriter::supports('مرحبا بالعالم'));
});

test('DOCX writer preserves Arabic Unicode in a real ZIP package', function () use ($tmpDir): void {
    $writer = new DocxWriter('السيرة الذاتية');
    $writer->setRtl(true);
    $writer->add('محمد أبو خشريف', 'Title', true, 20, 'right');
    $writer->add('مهندس برمجيات — غزة', 'Normal', false, 11, 'right');
    $bytes = $writer->build();
    assertSame('PK', substr($bytes, 0, 2));
    $docxPath = $tmpDir . '/cv-ar.docx';
    file_put_contents($docxPath, $bytes);
    $zip = new ZipArchive();
    assertSame(true, $zip->open($docxPath));
    $xml = (string) $zip->getFromName('word/document.xml');
    $zip->close();
    assertContains('محمد أبو خشريف', $xml);
    assertContains('w:rtl', $xml);
});

test('DOCX writer emits real bullet numbering and honours RTL alignment defaults', function () use ($tmpDir): void {
    $writer = new DocxWriter('RTL resume');
    $writer->setRtl(true);
    $writer->add('محمد أبو خشريف', 'Title', true);
    $writer->bullet('Built PHP payment APIs');
    $rtlPath = $tmpDir . '/cv-rtl.docx';
    file_put_contents($rtlPath, $writer->build());
    $zip = new ZipArchive();
    assertSame(true, $zip->open($rtlPath));
    $document = (string) $zip->getFromName('word/document.xml');
    $numbering = (string) $zip->getFromName('word/numbering.xml');
    $rels = (string) $zip->getFromName('word/_rels/document.xml.rels');
    $types = (string) $zip->getFromName('[Content_Types].xml');
    $styles = (string) $zip->getFromName('word/styles.xml');
    $zip->close();
    assertContains('<w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>', $document);
    assertContains('w:numFmt w:val="bullet"', $numbering);
    assertContains('<w:num w:numId="1">', $numbering);
    assertContains('relationships/numbering', $rels);
    assertContains('/word/numbering.xml', $types);
    assertNotContains('<w:numbering', $styles);
    assertContains('<w:bidi/>', $document);
    assertContains('<w:jc w:val="right"/>', $document);
    assertNotContains('<w:jc w:val="left"/>', $document);

    $ltr = new DocxWriter('Latin resume');
    $ltr->add('Jane Doe', 'Title', true);
    $ltrPath = $tmpDir . '/cv-ltr.docx';
    file_put_contents($ltrPath, $ltr->build());
    $ltrZip = new ZipArchive();
    assertSame(true, $ltrZip->open($ltrPath));
    $ltrDocument = (string) $ltrZip->getFromName('word/document.xml');
    $ltrZip->close();
    assertNotContains('<w:bidi/>', $ltrDocument);
    assertNotContains('<w:jc w:val="left"/>', $ltrDocument);

    $mixed = ResumeDocumentService::toDocx([
        'header' => ['name' => 'Sara Khalil'],
        'summary' => '',
        'experience' => [['title' => 'Engineer', 'company' => 'Gaza Tech', 'description' => 'قاد فريقاً هندسياً']],
    ]);
    $mixedPath = $tmpDir . '/cv-mixed.docx';
    file_put_contents($mixedPath, $mixed);
    $mixedZip = new ZipArchive();
    assertSame(true, $mixedZip->open($mixedPath));
    $mixedDocument = (string) $mixedZip->getFromName('word/document.xml');
    $mixedZip->close();
    assertContains('<w:bidi/>', $mixedDocument);
});

test('Arabic resumes prefer DOCX while Latin resumes keep PDF', function (): void {
    $arabic = ['summary' => 'مهندس برمجيات', 'experience' => []];
    $latin = ['summary' => 'Backend engineer', 'experience' => []];
    assertSame('docx', ResumeDocumentService::preferredFormat($arabic));
    assertSame('pdf', ResumeDocumentService::preferredFormat($latin));
});

// -------------------------------------------------------------------- queue

test('queue reserve, complete and stale recovery behave atomically', function (): void {
    $id = Queue::push('test.job', ['value' => 1]);
    $first = Queue::reserve();
    assertSame($id, (int) $first['id']);
    assertSame(1, (int) $first['attempts']);
    assertSame(null, Queue::reserve(), 'reserved jobs are not handed out twice');

    Database::update('queue_jobs', ['reserved_at' => '2000-01-01 00:00:00'], 'id = ?', [$id]);
    $second = Queue::reserve();
    assertSame($id, (int) $second['id']);
    assertSame(2, (int) $second['attempts']);
    Queue::complete($id);
    assertSame(0, Queue::size());
});

test('queue retries every failed job back onto its queue', function (): void {
    $type = 'test.retry_all_probe';
    Database::delete('failed_jobs', 'type = ?', [$type]);
    $first = Database::insert('failed_jobs', [
        'queue' => Queue::DEFAULT,
        'type' => $type,
        'payload' => json_encode(['n' => 1]),
        'error' => 'boom',
        'attempts' => 3,
        'failed_at' => now(),
        'created_at' => now(),
    ]);
    $second = Database::insert('failed_jobs', [
        'queue' => 'mail',
        'type' => $type,
        'payload' => json_encode(['n' => 2]),
        'error' => 'boom',
        'attempts' => 3,
        'failed_at' => now(),
        'created_at' => now(),
    ]);
    assertGreater(0, count(Database::select('SELECT id FROM failed_jobs WHERE type = ?', [$type])));
    $retried = Queue::retryFailed();
    assertTrue($retried >= 2, 'both failed jobs should be retried');
    assertSame(0, Database::count('failed_jobs', 'type = ?', [$type]));
    assertSame(2, Database::count('queue_jobs', 'type = ?', [$type]));
    $mail = Database::first('SELECT * FROM queue_jobs WHERE type = ? AND queue = ?', [$type, 'mail']);
    assertTrue($mail !== null, 'queue name should be preserved');
    assertSame('{"n":2}', (string) $mail['payload']);
    Database::delete('queue_jobs', 'type = ?', [$type]);
});

test('salary display formats ranges, periods and annual equivalents', function (): void {
    assertSame('USD 50,000 – 80,000', Salary::formatRange(50000, 80000));
    assertSame('EUR 60,000', Salary::formatRange(null, 60000, 'eur'));
    assertSame('USD 45,000', Salary::formatRange(45000, null));
    assertSame('', Salary::formatRange(null, null));
    assertSame('', Salary::formatRange(0, 0));
    assertSame('hour', Salary::periodBucket('Hourly'));
    assertSame('biweek', Salary::periodBucket('bi-weekly'));
    assertSame('month', Salary::periodBucket('per_month'));
    assertSame('semimonth', Salary::periodBucket('semi-monthly'));
    assertSame('semimonth', Salary::periodBucket('Semimonthly'));
    assertSame('semimonth', Salary::periodBucket('semi_monthly'));
    assertSame('year', Salary::periodBucket('Annual'));
    assertSame('other', Salary::periodBucket('project'));
    assertSame('', Salary::periodBucket(null));
    assertSame('USD 104,000 – 124,800', Salary::annualRange(50, 60, 'USD', 'hourly'));
    // Semi-monthly pay is 24 periods/year, not 12: 2,500 x 24 = 60,000.
    assertSame(60000.0, Salary::annualize(2500, 'semi-monthly'));
    assertSame(60000.0, Salary::annualize(2500, 'semimonthly'));
    assertSame('USD 60,000 – 72,000', Salary::annualRange(2500, 3000, 'USD', 'semi-monthly'));
    assertTrue(str_contains(Salary::annualSql('amt', 'per'), "LIKE '%semi-month%'") && str_contains(Salary::annualSql('amt', 'per'), '* 24'), 'annualSql annualizes semi-monthly at x24');
    assertSame(null, Salary::annualRange(50000, 60000, 'USD', 'yearly'));
    assertSame(null, Salary::annualRange(50000, 60000, 'USD', 'project'));
});

test('application follow-up filters separate due, upcoming and unscheduled rows', function () use ($makeJob, $makeApplication, $userId): void {
    assertSame('due', FollowUpFilter::normalize(' DUE '));
    assertSame('none', FollowUpFilter::normalize('none'));
    assertSame('', FollowUpFilter::normalize('bogus'));
    assertSame(null, FollowUpFilter::condition('all', '2026-06-15'));

    $today = '2026-06-15';
    $dueJob = $makeJob();
    $upcomingJob = $makeJob();
    $noneJob = $makeJob();
    $rejectedJob = $makeJob();
    $dueId = $makeApplication($dueJob, ['follow_up_at' => '2026-06-14']);
    $upcomingId = $makeApplication($upcomingJob, ['follow_up_at' => '2026-06-20']);
    $noneId = $makeApplication($noneJob);
    $rejectedId = $makeApplication($rejectedJob, ['follow_up_at' => '2026-06-10', 'status' => 'rejected']);

    $matching = static function (string $filter, string $today) use ($userId): array {
        $condition = FollowUpFilter::condition($filter, $today);
        assertTrue($condition !== null, 'condition should exist');
        $rows = Database::select(
            'SELECT a.id FROM applications a WHERE a.user_id = ? AND ' . $condition[0] . ' ORDER BY a.id ASC',
            array_merge([$userId], $condition[1])
        );
        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    };

    $due = $matching('due', $today);
    assertTrue(in_array($dueId, $due, true), 'due follow-up should be listed');
    assertFalse(in_array($rejectedId, $due, true), 'rejected applications are not due');
    $upcoming = $matching('upcoming', $today);
    assertTrue(in_array($upcomingId, $upcoming, true), 'future follow-up should be upcoming');
    $none = $matching('none', $today);
    assertTrue(in_array($noneId, $none, true), 'application without a date should be listed');
    assertFalse(in_array($dueId, $none, true), 'dated application should not be unset');

    foreach ([$dueId, $upcomingId, $noneId, $rejectedId] as $appId) {
        Database::delete('applications', 'id = ?', [$appId]);
    }
});

test('notification filters list unread items and single types', function (): void {
    $uid = Database::insert('users', [
        'name' => 'Notif Filter',
        'email' => 'notif-filter@example.test',
        'password_hash' => password_hash('Passw0rd!2026', PASSWORD_DEFAULT),
        'role' => 'user',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    try {
        $matchUnread = NotificationService::notify($uid, 'match', 'Match A');
        $matchRead = NotificationService::notify($uid, 'match', 'Match B');
        $system = NotificationService::notify($uid, 'system', 'System note');
        NotificationService::markRead($uid, $matchRead);
        assertSame('unread', NotificationFilter::normalizeStatus('UNREAD'));
        assertSame('all', NotificationFilter::normalizeStatus('bogus'));
        assertSame('job_alert', NotificationFilter::normalizeType('job_alert'));
        assertSame('', NotificationFilter::normalizeType('nope'));
        assertSame(3, NotificationService::countForUser($uid));
        assertSame(2, NotificationService::countForUser($uid, 'unread'));
        assertSame(1, NotificationService::countForUser($uid, 'unread', 'match'));
        assertSame(2, NotificationService::countForUser($uid, 'all', 'match'));
        $unreadMatch = NotificationService::listForUser($uid, 'unread', 'match');
        assertSame(1, count($unreadMatch));
        assertSame($matchUnread, (int) $unreadMatch[0]['id']);
        $systemRows = NotificationService::listForUser($uid, 'all', 'system');
        assertSame(1, count($systemRows));
        assertSame($system, (int) $systemRows[0]['id']);
    } finally {
        Database::delete('notifications', 'user_id = ?', [$uid]);
        Database::delete('users', 'id = ?', [$uid]);
    }
});

test('admin application filters search applicant data and validate status', function () use ($makeJob, $makeApplication): void {
    assertSame('interview', AdminApplicationFilter::normalizeStatus('Interview'));
    assertSame('', AdminApplicationFilter::normalizeStatus('bogus'));
    assertSame('hello', AdminApplicationFilter::normalizeQuery('  hello '));

    $jobId = $makeJob(['title' => 'Filterable Engineer', 'company' => 'FilterLabs Nine']);
    $appId = $makeApplication($jobId, ['status' => 'interview']);
    try {
        [$where, $params] = AdminApplicationFilter::where('filterlabs', '');
        $rows = Database::select(
            'SELECT a.id FROM applications a JOIN users u ON u.id = a.user_id JOIN jobs j ON j.id = a.job_id WHERE ' . $where,
            $params
        );
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        assertTrue(in_array($appId, $ids, true), 'search should match company case-insensitively');

        [$where, $params] = AdminApplicationFilter::where('filterable', 'interview');
        $rows = Database::select(
            'SELECT a.id FROM applications a JOIN users u ON u.id = a.user_id JOIN jobs j ON j.id = a.job_id WHERE ' . $where,
            $params
        );
        assertSame([$appId], array_map(static fn (array $row): int => (int) $row['id'], $rows));

        [$where, $params] = AdminApplicationFilter::where('filterable', 'offer');
        $rows = Database::select(
            'SELECT a.id FROM applications a JOIN users u ON u.id = a.user_id JOIN jobs j ON j.id = a.job_id WHERE ' . $where,
            $params
        );
        assertSame([], $rows, 'status filter should exclude other statuses');
    } finally {
        Database::delete('applications', 'id = ?', [$appId]);
        Database::delete('jobs', 'id = ?', [$jobId]);
    }
});

test('audit entries retain entity metadata for CSV exports', function (): void {
    Audit::log(1, 'admin.audit_export_probe', 'job', 42, ['query' => '=HYPERLINK("http://evil")']);
    $row = Database::first('SELECT * FROM audit_logs WHERE action = ? ORDER BY id DESC LIMIT 1', ['admin.audit_export_probe']);
    assertTrue($row !== null, 'audit entry should be written');
    assertSame('job', (string) $row['entity']);
    assertSame('42', (string) $row['entity_id']);
    $line = Csv::row([
        (string) $row['created_at'],
        (string) $row['action'],
        (string) $row['entity'],
        (string) $row['entity_id'],
        '=cmd',
        (string) ($row['ip'] ?? ''),
        (string) ($row['meta_json'] ?? ''),
    ]);
    $parsed = str_getcsv(trim($line), ',', '"', '');
    assertSame('admin.audit_export_probe', $parsed[1]);
    assertSame("'=cmd", $parsed[4]);
    assertTrue(str_contains($parsed[6], '=HYPERLINK'), 'metadata should be preserved');
    Database::delete('audit_logs', 'action = ?', ['admin.audit_export_probe']);
});

test('theme preference normalizes and resolves system mode', function (): void {
    assertSame('light', Theme::normalize(null));
    assertSame('light', Theme::normalize('unknown'));
    assertSame('dark', Theme::normalize('DARK'));
    assertSame('system', Theme::normalize(' System '));
    assertSame('dark', Theme::resolve('system', true));
    assertSame('light', Theme::resolve('system', false));
    assertSame('dark', Theme::resolve('dark', false));
    assertSame('light', Theme::resolve('bogus', true));
});

test('notifications can be deleted individually or cleared once read', function () use ($userId): void {
    $uid = Database::insert('users', [
        'name' => 'Notif Owner',
        'email' => 'notif-owner@example.test',
        'password_hash' => password_hash('Passw0rd!2026', PASSWORD_DEFAULT),
        'role' => 'user',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    try {
        $keep = NotificationService::notify($uid, 'system', 'Keep me');
        $read = NotificationService::notify($uid, 'system', 'Read me');
        $clear = NotificationService::notify($uid, 'system', 'Clear me');
        NotificationService::markRead($uid, $read);
        NotificationService::markRead($uid, $clear);
        assertSame(1, NotificationService::unreadCount($uid));
        assertFalse(NotificationService::delete($userId, $read), 'other users cannot delete a notification');
        assertTrue(NotificationService::delete($uid, $keep));
        assertSame(2, NotificationService::deleteRead($uid));
        assertSame(0, Database::count('notifications', 'user_id = ?', [$uid]));
    } finally {
        Database::delete('notifications', 'user_id = ?', [$uid]);
        Database::delete('users', 'id = ?', [$uid]);
    }
});

test('queue moves a job to failed_jobs after max attempts', function (): void {
    $id = Queue::push('test.fail', []);
    $job = Queue::reserve();
    assertSame($id, (int) $job['id']);
    $job['attempts'] = 3;
    $job['max_attempts'] = 3;
    Queue::fail($job, 'boom');
    assertSame(0, Queue::size());
    assertSame(1, Database::count('failed_jobs'));
});

// --------------------------------------------------------------------- auth

test('auth rejects wrong passwords and keeps sessions valid after revoking others', function () use ($userId): void {
    $_SESSION = [];
    $bad = \App\Core\Auth::attempt('sara@example.test', 'WrongPassword1');
    assertFalse($bad['ok']);
    assertTrue(isset($bad['error']));

    $ok = \App\Core\Auth::attempt('sara@example.test', 'CandidatePass!2026');
    assertTrue($ok['ok']);
    \App\Core\Auth::forget();
    assertTrue(\App\Core\Auth::check());
    assertSame($userId, \App\Core\Auth::id());

    \App\Core\Auth::revokeOtherSessions($userId);
    \App\Core\Auth::forget();
    assertTrue(\App\Core\Auth::check(), 'current session survives revoke');
    $_SESSION['sv'] = 'stale';
    \App\Core\Auth::forget();
    assertFalse(\App\Core\Auth::check(), 'stale session version rejected');
});

test('individual session revocation deletes only the target session', function () use ($userId): void {
    $uid = (int) Database::first('SELECT id FROM users WHERE email = ?', ['sara@example.test'])['id'];
    $currentHash = \App\Core\Auth::sessionHash();
    $curRow = Database::first('SELECT id FROM user_sessions WHERE user_id = ? AND session_hash = ?', [$uid, $currentHash]);
    assertTrue($curRow !== null, 'current session row expected');
    $otherRow = Database::insert('user_sessions', [
        'user_id' => $uid,
        'session_hash' => hash('sha256', 'other-session-' . $uid),
        'ip_address' => null,
        'user_agent' => 'other',
        'last_seen_at' => now(),
        'created_at' => now(),
    ]);
    try {
        assertFalse(\App\Core\Auth::revokeSession($uid, (int) $curRow['id']), 'current session cannot be revoked');
        assertTrue(\App\Core\Auth::revokeSession($uid, (int) $otherRow), 'other session revoked');
        assertSame(1, Database::count('user_sessions', 'user_id = ?', [$uid]));
        $left = Database::first('SELECT id FROM user_sessions WHERE user_id = ?', [$uid]);
        assertSame((int) $curRow['id'], (int) ($left['id'] ?? 0), 'current session row must survive');
    } finally {
        Database::delete('user_sessions', 'user_id = ?', [$uid]);
    }
});

test('deleting the session row signs that device out', function () use ($userId): void {
    $_SESSION = [];
    $ok = \App\Core\Auth::attempt('sara@example.test', 'CandidatePass!2026');
    assertTrue($ok['ok']);
    \App\Core\Auth::forget();
    assertTrue(\App\Core\Auth::check(), 'session row exists');
    Database::delete('user_sessions', 'user_id = ?', [$userId]);
    \App\Core\Auth::forget();
    assertFalse(\App\Core\Auth::check(), 'session without a user_sessions row is signed out');
});

test('rate limiter blocks the third attempt in a fixed window', function (): void {
    RateLimiter::clear('login:test');
    assertTrue(RateLimiter::hit('login:test', 2, 60)['allowed']);
    assertTrue(RateLimiter::hit('login:test', 2, 60)['allowed']);
    $blocked = RateLimiter::hit('login:test', 2, 60);
    assertFalse($blocked['allowed']);
    assertGreater(0, $blocked['retry_after']);
});

// -------------------------------------------------------------------- email

test('log mail driver records messages without claiming network delivery', function (): void {
    assertSame('log', Mailer::driver());
    assertFalse(Mailer::isConfigured(), 'log driver is not a delivery configuration');
    $result = Mailer::send('jobs@example.test', 'Application', '<p>Hello</p>');
    assertTrue($result['ok']);
    assertSame('log', $result['driver']);
    assertContains('No message was sent', $result['response']);
    assertTrue(is_file(STORAGE_PATH . '/logs/mail.log'));
});

// -------------------------------------------------------------- application

test('application submission never repeats a submitted application', function () use ($makeJob, $makeApplication, $userId): void {
    $jobId = $makeJob(['application_method' => 'email', 'application_email' => 'jobs@acme.test']);
    $appId = $makeApplication($jobId, ['status' => 'submitted', 'submitted_at' => now()]);
    $result = ApplicationService::submit($appId, $userId);
    assertFalse($result['ok']);
    assertSame('already_submitted', $result['error']);
});

test('closed jobs are blocked with requires_action evidence', function () use ($makeJob, $makeApplication, $userId): void {
    $jobId = $makeJob(['status' => 'closed']);
    $appId = $makeApplication($jobId);
    $result = ApplicationService::submit($appId, $userId);
    assertSame('job_closed', $result['error']);
    $app = ApplicationService::find($appId, $userId);
    assertSame('requires_action', $app['status']);
    assertSame('job_closed', $app['failure_reason']);
});

test('API, manual, missing-email and unconfigured-mail paths are honest', function () use ($makeJob, $makeApplication, $userId): void {
    $apiJob = $makeJob(['application_method' => 'api']);
    $apiApp = $makeApplication($apiJob, ['method' => 'api']);
    assertSame('api_not_supported', ApplicationService::submit($apiApp, $userId)['error']);

    $externalJob = $makeJob(['application_method' => 'external']);
    $externalApp = $makeApplication($externalJob, ['method' => 'external']);
    assertSame('manual_required', ApplicationService::submit($externalApp, $userId)['error']);

    $noEmailJob = $makeJob(['application_method' => 'email', 'application_email' => null]);
    $noEmailApp = $makeApplication($noEmailJob);
    assertSame('missing_employer_email', ApplicationService::submit($noEmailApp, $userId)['error']);

    $emailJob = $makeJob(['application_method' => 'email', 'application_email' => 'hr@acme.test']);
    $emailApp = $makeApplication($emailJob);
    $result = ApplicationService::submit($emailApp, $userId);
    assertSame('email_not_configured', $result['error']);
    assertTrue(isset($result['requires_action']));
});

test('auto-apply stops at the daily cap', function () use ($userId): void {
    $settings = [
        'enabled' => 1,
        'mode' => 'automatic',
        'auto_submit' => 1,
        'min_match_score' => 70,
        'max_per_day' => 1,
        'auto_generate_cv' => 1,
        'auto_generate_cover_letter' => 1,
    ];
    Database::execute(
        "UPDATE applications SET status = 'submitted', submitted_at = ? WHERE user_id = ?",
        [gmdate('Y-m-d H:i:s'), $userId]
    );
    $summary = AutoApplyService::runForUser($userId, $settings);
    assertSame(0, $summary['prepared']);
    assertSame(0, $summary['submitted']);
});

// ----------------------------------------------------------------------- AI

test('local AI writes a factual cover letter with no invented skills', function () use ($profileBundle, $userId): void {
    $bundle = $profileBundle();
    $job = [
        'title' => 'Senior PHP Engineer',
        'company' => 'Acme',
        'description' => 'Build PHP services with MySQL.',
        'required_skills' => json_encode(['PHP', 'MySQL']),
    ];
    $match = ['matched_skills' => ['PHP', 'MySQL'], 'missing_skills' => []];
    $result = AiContentService::coverLetter($userId, $bundle, $job, $match);
    assertSame('local', $result['engine'], 'cloud AI is off by default');
    assertContains('Sara Khalil', $result['content']);
    assertContains('Acme', $result['content']);
    assertNotContains('Kubernetes', $result['content']);
});

test('mock AI provider output is used when it passes validation', function () use ($profileBundle, $userId): void {
    $text = 'Dear Hiring Manager, I am Sara Khalil, a backend engineer with six years of experience building PHP and MySQL services. '
        . 'I have delivered REST APIs and worked with Git and Docker across small teams, and I care about reliable, documented systems. '
        . 'The Senior PHP Engineer role at Acme matches the work I do best, and I would welcome the chance to contribute. '
        . 'Thank you for your time and consideration.';
    AiManager::setProviderOverride(new FakeAiProvider([
        'ok' => true,
        'content' => $text,
        'error' => null,
        'status' => 200,
        'raw' => '{}',
    ]));
    Database::insert('user_ai_settings', [
        'user_id' => $userId,
        'enabled' => 1,
        'provider_slug' => 'openai',
        'base_url' => 'https://api.example.test/v1',
        'model' => 'test-model',
        'api_key_encrypted' => \App\Core\Crypto::encrypt('sk-test'),
        'consent_share_data' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $bundle = $profileBundle();
    $job = ['title' => 'Senior PHP Engineer', 'company' => 'Acme', 'required_skills' => json_encode(['PHP', 'MySQL'])];
    $result = AiContentService::coverLetter($userId, $bundle, $job, ['matched_skills' => ['PHP', 'MySQL'], 'missing_skills' => []]);
    assertSame('ai', $result['engine']);
    assertContains('Sara Khalil', $result['content']);
    assertSame('openai', $result['provider']);
    AiManager::setProviderOverride(null);
});

test('AI output containing an invented skill is rejected to the local engine', function () use ($profileBundle, $userId): void {
    $invented = str_repeat('I am a backend engineer with PHP and MySQL experience. ', 7)
        . 'I also run production Kubernetes clusters and Terraform at scale.';
    AiManager::setProviderOverride(new FakeAiProvider([
        'ok' => true,
        'content' => $invented,
        'error' => null,
        'status' => 200,
        'raw' => '{}',
    ]));
    $bundle = $profileBundle();
    $job = ['title' => 'Senior PHP Engineer', 'company' => 'Acme', 'required_skills' => json_encode(['PHP', 'MySQL'])];
    $result = AiContentService::coverLetter($userId, $bundle, $job, ['matched_skills' => ['PHP', 'MySQL'], 'missing_skills' => []]);
    assertSame('local', $result['engine']);
    assertContains('ai.output_rejected', (string) $result['error']);
    assertNotContains('Kubernetes', $result['content']);
    AiManager::setProviderOverride(null);
});

test('cloud AI failure falls back to the local engine with the real error', function () use ($profileBundle, $userId): void {
    AiManager::setProviderOverride(new FakeAiProvider([
        'ok' => false,
        'content' => '',
        'error' => 'connection refused',
        'status' => 0,
        'raw' => '',
    ]));
    $bundle = $profileBundle();
    $job = ['title' => 'Senior PHP Engineer', 'company' => 'Acme', 'required_skills' => json_encode(['PHP'])];
    $result = AiContentService::coverLetter($userId, $bundle, $job, ['matched_skills' => ['PHP'], 'missing_skills' => []]);
    assertSame('local', $result['engine']);
    assertSame('connection refused', $result['error']);
    AiManager::setProviderOverride(null);
});

// --------------------------------------------------------------- reminders

test('cron reminders notify once for due application follow-ups', function () use ($makeJob, $makeApplication, $userId): void {
    $job = $makeJob([
        'title' => 'Follow Up Engineer',
        'company' => 'Reminder Co',
        'original_url' => 'https://example.test/jobs/follow-up',
        'fingerprint' => hash('sha256', 'job-follow-up'),
    ]);
    $appId = $makeApplication($job, [
        'status' => 'submitted',
        'follow_up_at' => gmdate('Y-m-d', time() - 86400),
        'updated_at' => now(),
    ]);
    Database::execute('DELETE FROM notifications WHERE user_id = ? AND type = ?', [$userId, 'follow_up']);

    $first = \App\Services\CronRunner::run('reminders');
    assertTrue(($first['reminders']['ok'] ?? false) === true, 'reminders task ok');
    $count = (int) Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = ? AND link = ?', [$userId, 'follow_up', '/applications/' . $appId], 0);
    assertSame(1, $count, 'one follow-up notification created');

    $second = \App\Services\CronRunner::run('reminders');
    assertTrue(($second['reminders']['ok'] ?? false) === true, 'reminders task ok on rerun');
    $count2 = (int) Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = ? AND link = ?', [$userId, 'follow_up', '/applications/' . $appId], 0);
    assertSame(1, $count2, 'follow-up notification not duplicated within window');
});

// ----------------------------------------------------------- saved searches

test('cron alerts notify matching saved searches once and link to new jobs', function () use ($makeJob, $userId): void {
    Database::execute('DELETE FROM job_filters');
    Database::execute("DELETE FROM system_settings WHERE setting_key = 'last_job_alert_id'");
    Database::execute("DELETE FROM notifications WHERE user_id = ? AND type = 'job_alert'", [$userId]);

    $source = Database::first('SELECT id, slug FROM job_sources ORDER BY id ASC LIMIT 1');
    assertTrue($source !== null, 'seeded source exists');

    $oldJob = $makeJob([
        'title' => 'Legacy PHP Engineer',
        'company' => 'Old Co',
        'description' => 'A PHP role listed before the saved search existed.',
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/legacy-alert',
        'fingerprint' => hash('sha256', 'job-legacy-alert'),
        'created_at' => gmdate('Y-m-d H:i:s', time() - 3600),
        'collected_at' => gmdate('Y-m-d H:i:s', time() - 3600),
        'updated_at' => now(),
    ]);

    $filtersJson = json_encode([
        'q' => 'php',
        'remote' => 'remote',
        'type' => 'full_time',
        'level' => 'mid',
        'country' => 'PS',
        'source' => (string) $source['slug'],
    ], JSON_UNESCAPED_UNICODE);
    Database::insert('job_filters', [
        'user_id' => $userId,
        'name' => 'Remote PHP Mid',
        'filters_json' => $filtersJson,
        'is_default' => 0,
        'created_at' => gmdate('Y-m-d H:i:s', time() - 60),
    ]);

    $matchingJob = $makeJob([
        'title' => 'PHP Backend Engineer',
        'company' => 'Gaza Remote Co',
        'description' => 'Build PHP APIs remotely from Palestine.',
        'country' => 'PS',
        'is_remote' => 'remote',
        'employment_type' => 'full_time',
        'experience_level' => 'mid',
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/alert-match',
        'fingerprint' => hash('sha256', 'job-alert-match'),
        'created_at' => now(),
        'collected_at' => now(),
        'updated_at' => now(),
    ]);
    $makeJob([
        'title' => 'PHP Onsite Intern',
        'company' => 'Gaza Office Co',
        'description' => 'A PHP role that does not match the saved filters.',
        'country' => 'PS',
        'is_remote' => 'onsite',
        'employment_type' => 'full_time',
        'experience_level' => 'internship',
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/alert-nomatch',
        'fingerprint' => hash('sha256', 'job-alert-nomatch'),
        'created_at' => now(),
        'collected_at' => now(),
        'updated_at' => now(),
    ]);

    $first = \App\Services\CronRunner::run('alerts');
    assertTrue(($first['alerts']['ok'] ?? false) === true, 'alerts task ok');
    $rows = Database::select(
        "SELECT * FROM notifications WHERE user_id = ? AND type = 'job_alert' ORDER BY id ASC",
        [$userId]
    );
    assertSame(1, count($rows), 'one alert notification created');
    assertSame('/jobs/' . $matchingJob, (string) $rows[0]['link'], 'single match links to the job');
    assertContains('Remote PHP Mid', (string) $rows[0]['title']);

    $rerun = \App\Services\CronRunner::run('alerts');
    assertTrue(($rerun['alerts']['ok'] ?? false) === true, 'alerts task ok on rerun');
    $countRerun = (int) Database::value(
        "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'job_alert'",
        [$userId],
        0
    );
    assertSame(1, $countRerun, 'alerts are not duplicated on rerun');

    $makeJob([
        'title' => 'PHP API Engineer',
        'company' => 'Gaza Remote Co',
        'description' => 'PHP role, remote.',
        'country' => 'PS',
        'is_remote' => 'remote',
        'employment_type' => 'full_time',
        'experience_level' => 'mid',
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/alert-match-two',
        'fingerprint' => hash('sha256', 'job-alert-match-two'),
        'created_at' => now(),
        'collected_at' => now(),
        'updated_at' => now(),
    ]);
    $makeJob([
        'title' => 'PHP Platform Engineer',
        'company' => 'Gaza Remote Co',
        'description' => 'PHP role, remote.',
        'country' => 'PS',
        'is_remote' => 'remote',
        'employment_type' => 'full_time',
        'experience_level' => 'mid',
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/alert-match-three',
        'fingerprint' => hash('sha256', 'job-alert-match-three'),
        'created_at' => now(),
        'collected_at' => now(),
        'updated_at' => now(),
    ]);

    $second = \App\Services\CronRunner::run('alerts');
    assertTrue(($second['alerts']['ok'] ?? false) === true, 'alerts task ok for new jobs');
    $latest = Database::first(
        "SELECT * FROM notifications WHERE user_id = ? AND type = 'job_alert' ORDER BY id DESC LIMIT 1",
        [$userId]
    );
    assertTrue($latest !== null, 'second alert notification created');
    $link = (string) $latest['link'];
    assertTrue(str_starts_with($link, '/jobs?'), 'multiple matches link to filtered job board');
    assertContains('2', (string) $latest['body']);
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
    assertSame('php', $query['q'] ?? null);
    assertSame((string) $source['slug'], $query['source'] ?? null);
    assertNotContains('/jobs/' . $oldJob, (string) json_encode($rows));
});

// ---------------------------------------------------------- job search filters

test('job search filters validate input, annualize salaries and build consistent SQL', function () use ($makeJob): void {
    $invalid = JobSearchFilters::normalize([
        'q' => "  PHP\x00  ",
        'remote' => 'moon',
        'type' => 'nope',
        'level' => 'boss',
        'country' => 'palestine',
        'source' => '../bad',
        'sort' => 'weird',
        'salary_min' => '-5',
        'since' => '14',
    ]);
    assertSame('PHP', $invalid['q']);
    assertSame('', $invalid['remote']);
    assertSame('', $invalid['type']);
    assertSame('', $invalid['level']);
    assertSame('', $invalid['country']);
    assertSame('', $invalid['source']);
    assertSame('latest', $invalid['sort']);
    assertSame(0, $invalid['salary_min']);
    assertSame(0, $invalid['since']);
    assertSame([], JobSearchFilters::saveable(['sort' => 'match', 'remote' => 'moon']), 'sort and invalid values are not saveable');

    $valid = JobSearchFilters::normalize([
        'q' => '  PHP  ',
        'remote' => 'remote',
        'type' => 'full_time',
        'level' => 'mid',
        'country' => 'ps',
        'source' => 'Remotive',
        'sort' => 'match',
        'salary_min' => '30000.4',
        'since' => '7',
    ]);
    assertSame('remotive', $valid['source']);
    assertSame('PS', $valid['country']);
    assertSame(30000, $valid['salary_min']);
    assertSame(7, $valid['since']);
    assertSame([
        'q' => 'PHP',
        'remote' => 'remote',
        'type' => 'full_time',
        'level' => 'mid',
        'country' => 'PS',
        'source' => 'remotive',
        'salary_min' => 30000,
        'since' => 7,
    ], JobSearchFilters::saveable($valid), 'saved search keeps filters but not sort');

    assertSame(60000.0, Salary::annualize(5000, 'month'));
    assertSame(104000.0, Salary::annualize(50, 'hour'));
    assertSame(90000.0, Salary::annualize(90000, null));

    $source = Database::first('SELECT id, slug FROM job_sources ORDER BY id ASC LIMIT 1');
    assertTrue($source !== null, 'seeded source exists');
    $now = time();
    $makeJob([
        'title' => 'FilterTest Monthly Role',
        'company' => 'Filter Co',
        'salary_min' => 4000,
        'salary_max' => 5000,
        'salary_period' => 'month',
        'salary_currency' => 'USD',
        'published_at' => gmdate('Y-m-d H:i:s', $now - 3600),
        'collected_at' => gmdate('Y-m-d H:i:s', $now - 3600),
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/filter-monthly',
        'fingerprint' => hash('sha256', 'filter-monthly'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $makeJob([
        'title' => 'FilterTest Annual Low Role',
        'company' => 'Filter Co',
        'salary_min' => 30000,
        'salary_max' => 35000,
        'salary_period' => 'year',
        'salary_currency' => 'USD',
        'published_at' => gmdate('Y-m-d H:i:s', $now - 3600),
        'collected_at' => gmdate('Y-m-d H:i:s', $now - 3600),
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/filter-annual-low',
        'fingerprint' => hash('sha256', 'filter-annual-low'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $makeJob([
        'title' => 'FilterTest Annual High Old Role',
        'company' => 'Filter Co',
        'salary_min' => 120000,
        'salary_max' => 130000,
        'salary_period' => 'year',
        'salary_currency' => 'USD',
        'published_at' => gmdate('Y-m-d H:i:s', $now - 40 * 86400),
        'collected_at' => gmdate('Y-m-d H:i:s', $now - 40 * 86400),
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/filter-old-high',
        'fingerprint' => hash('sha256', 'filter-old-high'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $makeJob([
        'title' => 'FilterTest No Salary Role',
        'company' => 'Filter Co',
        'salary_min' => null,
        'salary_max' => null,
        'salary_period' => null,
        'published_at' => gmdate('Y-m-d H:i:s', $now - 3600),
        'collected_at' => gmdate('Y-m-d H:i:s', $now - 3600),
        'source_id' => (int) $source['id'],
        'original_url' => 'https://example.test/jobs/filter-no-salary',
        'fingerprint' => hash('sha256', 'filter-no-salary'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $params = [];
    $conditions = array_merge(
        ["j.status = 'active'", "j.title LIKE 'FilterTest %'"],
        JobSearchFilters::where(['salary_min' => 55000, 'since' => 7, 'source' => (string) $source['slug']], $params, $now)
    );
    $rows = Database::select(
        'SELECT j.title FROM jobs j LEFT JOIN job_sources s ON s.id = j.source_id WHERE '
        . implode(' AND ', $conditions) . ' ORDER BY j.title',
        $params
    );
    assertSame(['FilterTest Monthly Role'], array_map(static fn (array $r): string => (string) $r['title'], $rows), 'salary + freshness + source filters');

    $orderParams = [];
    $orderRows = Database::select(
        "SELECT j.title FROM jobs j WHERE j.title LIKE 'FilterTest %' AND COALESCE(j.salary_max, j.salary_min) IS NOT NULL"
        . ' ORDER BY ' . Salary::annualSql('COALESCE(j.salary_max, j.salary_min)', 'j.salary_period') . ' DESC, j.title ASC',
        $orderParams
    );
    assertSame(
        ['FilterTest Annual High Old Role', 'FilterTest Monthly Role', 'FilterTest Annual Low Role'],
        array_map(static fn (array $r): string => (string) $r['title'], $orderRows),
        'salary ordering annualizes pay periods'
    );

    assertTrue(JobSearchFilters::matches([
        'title' => 'PHP Role',
        'company' => 'Co',
        'description' => '',
        'salary_max' => 5000,
        'salary_period' => 'month',
        'published_at' => gmdate('Y-m-d H:i:s', $now - 3600),
    ], ['q' => 'php', 'salary_min' => 55000, 'since' => 7], $now), 'in-memory matcher accepts annualized salary');
    assertFalse(JobSearchFilters::matches([
        'title' => 'PHP Role',
        'company' => 'Co',
        'description' => '',
        'salary_max' => 30000,
        'salary_period' => 'year',
        'published_at' => gmdate('Y-m-d H:i:s', $now - 3600),
    ], ['q' => 'php', 'salary_min' => 55000], $now), 'in-memory matcher rejects low salary');
    assertFalse(JobSearchFilters::matches([
        'title' => 'PHP Role',
        'company' => 'Co',
        'description' => '',
        'salary_max' => 90000,
        'salary_period' => 'year',
        'published_at' => gmdate('Y-m-d H:i:s', $now - 40 * 86400),
    ], ['q' => 'php', 'since' => 7], $now), 'in-memory matcher rejects stale postings');
});

test('keyword search matches skills and tags in SQL and memory matching', function () use ($makeJob): void {
    $skillJob = $makeJob([
        'title' => 'SkillSearch Role',
        'company' => 'Skill Co',
        'required_skills' => json_encode(['Docker', 'Kubernetes']),
        'tags' => '[]',
    ]);
    $tagJob = $makeJob([
        'title' => 'TagSearch Role',
        'company' => 'Tag Co',
        'required_skills' => '[]',
        'tags' => json_encode(['angular']),
    ]);

    $params = [];
    $conditions = array_merge(["j.status = 'active'"], JobSearchFilters::where(['q' => 'kubernetes'], $params));
    $rows = Database::select(
        'SELECT j.id FROM jobs j WHERE ' . implode(' AND ', $conditions),
        $params
    );
    assertSame([$skillJob], array_map(static fn (array $r): int => (int) $r['id'], $rows), 'SQL keyword search finds skill match');

    $params = [];
    $conditions = array_merge(["j.status = 'active'"], JobSearchFilters::where(['q' => 'angular'], $params));
    $rows = Database::select(
        'SELECT j.id FROM jobs j WHERE ' . implode(' AND ', $conditions),
        $params
    );
    assertSame([$tagJob], array_map(static fn (array $r): int => (int) $r['id'], $rows), 'SQL keyword search finds tag match');

    $skillRow = Database::first('SELECT * FROM jobs WHERE id = ?', [$skillJob]) ?? [];
    assertTrue(JobSearchFilters::matches($skillRow, ['q' => 'docker']), 'memory match on skill');
    assertFalse(JobSearchFilters::matches($skillRow, ['q' => 'angular']), 'memory no match for unrelated keyword');
    $tagRow = Database::first('SELECT * FROM jobs WHERE id = ?', [$tagJob]) ?? [];
    assertTrue(JobSearchFilters::matches($tagRow, ['q' => 'angular']), 'memory match on tag');
});

test('related jobs include shared skills plus same category or company', function () use ($makeJob): void {
    $current = [
        'id' => 1,
        'company' => 'Acme',
        'category' => 'Engineering',
        'required_skills' => json_encode(['PHP']),
    ];
    $candidates = [
        ['id' => 2, 'company' => 'Beta', 'category' => null, 'required_skills' => json_encode(['Docker'])],
        ['id' => 3, 'company' => 'Gamma', 'category' => null, 'required_skills' => json_encode(['PHP', 'Go'])],
        ['id' => 4, 'company' => 'Acme', 'category' => null, 'required_skills' => json_encode(['Go'])],
    ];
    $related = JobRelated::pick($current, $candidates);
    assertSame([3, 4], array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $related), 'related picks skill and company matches');

    $categoryMate = [['id' => 5, 'company' => 'Zeta', 'category' => 'Engineering', 'required_skills' => '[]']];
    $picked = JobRelated::pick($current, $categoryMate);
    assertSame([5], array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $picked), 'same category counts as related');

    $limited = JobRelated::pick($current, $candidates, 1);
    assertSame([3], array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $limited), 'limit respected');

    $skillJob = $makeJob(['title' => 'Skill Current', 'required_skills' => json_encode(['PHP'])]);
    $skillBuddy = $makeJob(['title' => 'Skill Buddy', 'required_skills' => json_encode(['PHP', 'Go'])]);
    $unrelated = $makeJob(['title' => 'Unrelated Role', 'required_skills' => json_encode(['Rust'])]);
    $currentRow = Database::first('SELECT * FROM jobs WHERE id = ?', [$skillJob]) ?? [];
    $candidates = Database::select(
        'SELECT * FROM jobs WHERE id IN (?, ?) ORDER BY id ASC',
        [$skillBuddy, $unrelated]
    );
    $related = JobRelated::pick($currentRow, $candidates);
    assertSame([$skillBuddy], array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $related), 'DB rows with shared skill are related');
    $unrelatedRow = Database::first('SELECT * FROM jobs WHERE id = ?', [$unrelated]) ?? [];
    $others = Database::select(
        'SELECT * FROM jobs WHERE id IN (?, ?) ORDER BY id ASC',
        [$skillJob, $skillBuddy]
    );
    $related2 = JobRelated::pick($unrelatedRow, $others);
    assertSame([], $related2, 'unrelated job has no related rows');
});

test('saved search names are normalized consistently', function (): void {
    assertSame('Remote PHP', JobSearchFilters::cleanName("  Remote \x00  PHP  "));
    assertSame('My search', JobSearchFilters::cleanName('   ', 'My search'));
    assertSame('', JobSearchFilters::cleanName(null));
    assertSame(120, mb_strlen(JobSearchFilters::cleanName(str_repeat('a', 150))));
});

test('csv export neutralizes formula injection and quotes fields', function (): void {
    $row = Csv::row(['=SUM(A1:A2)', '+1+1', ' -cmd', '@evil', 'plain', "multi\nline", 'a,"b"', null, 42]);
    assertTrue(str_ends_with($row, "\r\n"));
    $parsed = str_getcsv($row, ',', '"', '');
    assertSame("'=SUM(A1:A2)", $parsed[0]);
    assertSame("'+1+1", $parsed[1]);
    assertSame("' -cmd", $parsed[2]);
    assertSame("'@evil", $parsed[3]);
    assertSame('plain', $parsed[4]);
    assertSame("multi\nline", $parsed[5]);
    assertSame('a,"b"', $parsed[6]);
    assertSame('', $parsed[7]);
    assertSame('42', $parsed[8]);
    assertSame("'\t=x", Csv::neutralize("\t=x"));
    assertSame('', Csv::neutralize(''));
});

test('ical export escapes, folds and builds all-day events', function (): void {
    assertSame('Line\\; one\\, two\\\\three\\nnext', Ical::escape("Line; one, two\\three\r\nnext"));
    $folded = Ical::fold('SUMMARY:' . str_repeat('a', 100));
    $lines = explode("\r\n", $folded);
    assertGreater(1, count($lines));
    foreach ($lines as $line) {
        assertLessOrEqual(75, strlen($line));
    }
    assertTrue(str_starts_with($lines[1], ' '));
    assertSame('SUMMARY:' . str_repeat('a', 100), str_replace("\r\n ", '', $folded));
    $arabic = Ical::fold('SUMMARY:' . str_repeat('وظيفة ', 30));
    assertTrue(mb_check_encoding($arabic, 'UTF-8'));
    foreach (explode("\r\n", $arabic) as $line) {
        assertLessOrEqual(75, strlen($line));
    }
    $ics = Ical::build([[
        'uid' => 'follow-up-7@example.test',
        'date' => '2026-12-25',
        'summary' => 'Follow up: Dev; at Acme, Inc.',
        'description' => "Line one\nLine two",
        'url' => 'https://example.test/applications/7',
    ], [
        'uid' => 'bad',
        'date' => 'not-a-date',
        'summary' => 'skip',
    ]], 'Follow-ups', 1766400000);
    assertContains("BEGIN:VCALENDAR\r\n", $ics);
    assertContains("DTSTART;VALUE=DATE:20261225\r\n", $ics);
    assertContains("DTEND;VALUE=DATE:20261226\r\n", $ics);
    assertContains('SUMMARY:Follow up: Dev\\; at Acme\\, Inc.', $ics);
    assertContains('DESCRIPTION:Line one\\nLine two', $ics);
    assertContains('URL:https://example.test/applications/7', $ics);
    assertContains("END:VCALENDAR\r\n", $ics);
    assertFalse(str_contains($ics, 'not-a-date'));
    assertTrue(str_ends_with($ics, "\r\n"));
    $injected = Ical::build([[
        'uid' => 'x@example.test',
        'date' => '2026-12-25',
        'summary' => 'Follow up',
        'url' => "https://example.test/a\r\nBEGIN:VEVENT\r\nSUMMARY:Injected",
    ], [
        'uid' => 'y@example.test',
        'date' => '2026-12-26',
        'summary' => 'Follow up',
        'url' => 'javascript:alert(1)',
    ]], 'Follow-ups', 1766400000);
    assertSame(2, substr_count($injected, 'BEGIN:VEVENT'));
    assertFalse(str_contains($injected, 'Injected'));
    assertFalse(str_contains($injected, 'javascript:'));
});

test('hidden jobs helper cleans, caps and restores ids', function (): void {
    assertSame([3, 7], HiddenJobs::clean(['3', 7, 3, -1, 'x', 0, null]));
    assertSame([], HiddenJobs::clean('not array'));
    assertSame([5], HiddenJobs::add([5], 5));
    assertSame([5, 9], HiddenJobs::add([5], 9));
    assertSame([], HiddenJobs::add([], 0));
    $capped = HiddenJobs::add(range(1, HiddenJobs::LIMIT), HiddenJobs::LIMIT + 1);
    assertSame(HiddenJobs::LIMIT, count($capped));
    assertSame(2, $capped[0]);
    assertSame(HiddenJobs::LIMIT + 1, $capped[HiddenJobs::LIMIT - 1]);
    assertSame([3, 7], HiddenJobs::remove([3, 5, 7], 5));
});

test('job alerts respect salary and freshness filters', function () use ($makeJob, $userId): void {
    Database::execute('DELETE FROM job_filters');
    Database::execute("DELETE FROM system_settings WHERE setting_key = 'last_job_alert_id'");
    Database::execute("DELETE FROM notifications WHERE user_id = ? AND type = 'job_alert'", [$userId]);

    Database::insert('job_filters', [
        'user_id' => $userId,
        'name' => 'Well Paid Recent',
        'filters_json' => json_encode(['q' => 'Alert Filter', 'salary_min' => 50000, 'since' => 7], JSON_UNESCAPED_UNICODE),
        'is_default' => 0,
        'created_at' => gmdate('Y-m-d H:i:s', time() - 60),
    ]);

    $good = $makeJob([
        'title' => 'Alert Filter Good Role',
        'company' => 'Alert Filter Co',
        'salary_min' => 5000,
        'salary_max' => 6000,
        'salary_period' => 'month',
        'published_at' => gmdate('Y-m-d H:i:s', time() - 3600),
        'collected_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $makeJob([
        'title' => 'Alert Filter Low Pay Role',
        'company' => 'Alert Filter Co',
        'salary_min' => 25000,
        'salary_max' => 30000,
        'salary_period' => 'year',
        'published_at' => gmdate('Y-m-d H:i:s', time() - 3600),
        'collected_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $makeJob([
        'title' => 'Alert Filter Old Posting Role',
        'company' => 'Alert Filter Co',
        'salary_min' => 90000,
        'salary_max' => 100000,
        'salary_period' => 'year',
        'published_at' => gmdate('Y-m-d H:i:s', time() - 10 * 86400),
        'collected_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $result = \App\Services\CronRunner::run('alerts');
    assertTrue(($result['alerts']['ok'] ?? false) === true, 'alerts task ok');
    $rows = Database::select(
        "SELECT * FROM notifications WHERE user_id = ? AND type = 'job_alert' ORDER BY id ASC",
        [$userId]
    );
    assertSame(1, count($rows), 'only the matching job triggers an alert');
    assertSame('/jobs/' . $good, (string) $rows[0]['link'], 'alert links to the matching job');
});

// ------------------------------------------------------------- schema upgrades

test('schema upgrade creates missing indexes and late sources and maintenance records version', function (): void {
    $pdo = Database::connection();
    assertSame(0, Schema::upgrade($pdo, 'sqlite'), 'upgrade is a no-op when schema is current');
    Database::execute('DROP INDEX idx_jobs_status_published');
    assertSame(1, Schema::upgrade($pdo, 'sqlite'), 'upgrade recreates a dropped index');
    $exists = (int) Database::value(
        "SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'idx_jobs_status_published'",
        [],
        0
    );
    assertSame(1, $exists, 'dropped index exists again');

    Database::execute("DELETE FROM job_sources WHERE slug = 'jobicy'");
    assertSame(1, Schema::upgrade($pdo, 'sqlite'), 'upgrade inserts a missing late source');
    assertSame(1, Database::count('job_sources', "slug = 'jobicy'"), 'late source restored');
    assertSame(0, Schema::upgrade($pdo, 'sqlite'), 'source seeding is idempotent');

    \App\Services\SystemService::set('schema_version', Schema::VERSION - 1);
    Database::execute('DROP INDEX idx_job_filters_user');
    $result = \App\Services\CronRunner::run('maintenance');
    assertTrue(($result['maintenance']['ok'] ?? false) === true, 'maintenance task ok');
    assertSame(Schema::VERSION, (int) \App\Services\SystemService::get('schema_version', 0), 'schema version recorded');
    $exists = (int) Database::value(
        "SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'idx_job_filters_user'",
        [],
        0
    );
    assertSame(1, $exists, 'maintenance upgrade recreated the missing index');
});

// ------------------------------------------------------------------- seo/feed

test('JobPosting schema exposes structured data for search engines', function (): void {
    $schema = JobPostingSchema::forJob([
        'id' => 42,
        'external_id' => 'ext-42',
        'title' => 'Senior PHP Engineer',
        'company' => 'Acme & Sons',
        'company_logo' => 'https://acme.test/logo.png',
        'description' => '<p>Build <strong>PHP</strong> services &amp; APIs.</p><script>alert(1)</script>',
        'location' => 'Berlin',
        'country' => 'DE',
        'is_remote' => 'remote',
        'employment_type' => 'full_time',
        'category' => 'Engineering',
        'salary_min' => 60000,
        'salary_max' => 80000,
        'salary_currency' => 'eur',
        'salary_period' => 'yearly',
        'published_at' => '2026-12-01 10:00:00',
        'expires_at' => '2027-01-01 00:00:00',
        'source_name' => 'Jobicy',
    ], 'https://aijob.code-elta6ur.net/jobs/42');

    assertSame('JobPosting', $schema['@type']);
    assertSame('Senior PHP Engineer', $schema['title']);
    assertContains('Build PHP services & APIs.', $schema['description']);
    assertFalse(str_contains($schema['description'], 'alert'), 'script content stripped');
    assertSame('2026-12-01T10:00:00Z', $schema['datePosted']);
    assertSame('2027-01-01T00:00:00Z', $schema['validThrough']);
    assertSame('FULL_TIME', $schema['employmentType']);
    assertSame('TELECOMMUTE', $schema['jobLocationType']);
    assertSame('DE', $schema['jobLocation']['address']['addressCountry']);
    assertSame('Berlin', $schema['jobLocation']['address']['addressLocality']);
    assertSame('EUR', $schema['baseSalary']['currency']);
    assertSame(60000.0, $schema['baseSalary']['value']['minValue']);
    assertSame(80000.0, $schema['baseSalary']['value']['maxValue']);
    assertSame('YEAR', $schema['baseSalary']['value']['unitText']);
    assertSame('https://acme.test/logo.png', $schema['hiringOrganization']['logo']);
    assertSame('PropertyValue', $schema['identifier']['@type']);
    assertSame('ext-42', $schema['identifier']['value']);
    assertSame('https://aijob.code-elta6ur.net/jobs/42', $schema['url']);

    assertSame('INTERN', JobPostingSchema::employmentType('Internship'));
    assertSame('PART_TIME', JobPostingSchema::employmentType('part_time'));
    assertSame('CONTRACTOR', JobPostingSchema::employmentType('Freelance'));
    assertSame(null, JobPostingSchema::employmentType(''));

    $hourly = JobPostingSchema::forJob([
        'title' => 'Contract Role',
        'company' => 'Co',
        'employment_type' => 'contract',
        'salary_min' => 25,
        'salary_max' => 25,
        'salary_currency' => 'usd',
        'salary_period' => 'hourly',
    ], 'https://example.test/jobs/1');
    assertSame('CONTRACTOR', $hourly['employmentType']);
    assertSame('HOUR', $hourly['baseSalary']['value']['unitText']);
    assertSame(25.0, $hourly['baseSalary']['value']['value']);
    assertFalse(isset($hourly['baseSalary']['value']['minValue']));

    $minimal = JobPostingSchema::forJob(['title' => 'Role', 'company' => 'Co'], 'https://example.test/jobs/2');
    assertSame('JobPosting', $minimal['@type']);
    assertFalse(isset($minimal['baseSalary']));
    assertFalse(isset($minimal['jobLocation']));
});

test('public jobs RSS feed is valid XML with escaped titles and descriptions', function (): void {
    $jobs = [
        [
            'id' => 7,
            'title' => 'PHP & Laravel <Developer>',
            'company' => 'Acme "Ops"',
            'description' => '<p>Build things &amp; ship fast.</p>',
            'category' => 'Engineering',
            'tags' => json_encode(['PHP', 'Remote']),
            'published_at' => '2026-12-01 10:00:00',
            'collected_at' => '2026-12-01 10:05:00',
            'source_name' => 'Jobicy',
        ],
        [
            'id' => 8,
            'title' => 'Designer',
            'company' => 'Studio',
            'description' => '',
            'published_at' => '2026-12-02 09:30:00',
        ],
    ];
    $xml = JobFeed::rss($jobs, 'https://aijob.code-elta6ur.net/', 'Latest jobs', 'New & fresh jobs', 'en');
    $previous = libxml_use_internal_errors(true);
    $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    assertTrue($doc !== false, 'feed XML parses');
    assertSame('rss', $doc->getName());
    $channel = $doc->channel;
    assertSame('Latest jobs', (string) $channel->title);
    assertSame('https://aijob.code-elta6ur.net/jobs', (string) $channel->link);
    assertSame('New & fresh jobs', (string) $channel->description);
    assertSame(2, count($channel->item));
    assertContains('<atom:link href="https://aijob.code-elta6ur.net/jobs.rss" rel="self" type="application/rss+xml" />', $xml);

    $first = $channel->item[0];
    assertSame('PHP & Laravel <Developer> — Acme "Ops"', (string) $first->title);
    assertSame('https://aijob.code-elta6ur.net/jobs/7', (string) $first->link);
    assertSame('https://aijob.code-elta6ur.net/jobs/7', (string) $first->guid);
    assertSame('Tue, 01 Dec 2026 10:00:00 GMT', (string) $first->pubDate);
    assertContains('Build things & ship fast.', (string) $first->description);
    assertFalse(str_contains((string) $first->description, '<p>'), 'html stripped from description');
    assertSame('Engineering', (string) $first->category[0]);

    $second = $channel->item[1];
    assertSame('Designer — Studio', (string) $second->title);
    assertSame('Studio', (string) $second->description);
    assertSame('Wed, 02 Dec 2026 09:30:00 GMT', (string) $second->pubDate);

    $empty = JobFeed::rss([], 'https://aijob.code-elta6ur.net', 'Empty', 'No jobs');
    $emptyDoc = simplexml_load_string($empty, SimpleXMLElement::class, LIBXML_NONET);
    assertTrue($emptyDoc !== false, 'empty feed is still valid XML');
    assertSame(0, count($emptyDoc->channel->item));
});

test('uploaded resume validation checks extension, size, upload status and real MIME signature', function () use ($tmpDir): void {
    $allowed = UploadedFile::allowedExtensions();
    assertSame('no_file', UploadedFile::validate([], $allowed));
    assertSame('no_file', UploadedFile::validate(['error' => UPLOAD_ERR_NO_FILE], $allowed));

    $tooLarge = ['name' => 'resume.pdf', 'tmp_name' => 'x', 'size' => 999999, 'error' => UPLOAD_ERR_OK];
    assertSame('too_large', UploadedFile::validate($tooLarge, $allowed, 10));

    assertSame('bad_extension', UploadedFile::validate(['name' => 'resume.exe', 'tmp_name' => 'x', 'error' => UPLOAD_ERR_OK], $allowed));

    $fakePdf = $tmpDir . '/fake.pdf';
    file_put_contents($fakePdf, "%PDF-1.4 fake\n");
    assertSame('not_uploaded', UploadedFile::validate(['name' => 'resume.pdf', 'tmp_name' => $fakePdf, 'error' => UPLOAD_ERR_OK], $allowed));

    $renamed = $tmpDir . '/resume.txt';
    file_put_contents($renamed, "%PDF-1.4 fake\n");
    $res = UploadedFile::validate(['name' => 'resume.txt', 'tmp_name' => $renamed, 'error' => UPLOAD_ERR_OK], $allowed, null, false);
    assertSame('bad_mime', $res);

    $validPdf = $tmpDir . '/resume.pdf';
    file_put_contents($validPdf, "%PDF-1.4\nfake");
    $res = UploadedFile::validate(['name' => 'resume.pdf', 'tmp_name' => $validPdf, 'error' => UPLOAD_ERR_OK], $allowed, null, false);
    assertSame(null, $res);

    $txtPath = $tmpDir . '/resume.txt';
    file_put_contents($txtPath, "John Doe\nSenior Engineer");
    $res = UploadedFile::validate(['name' => 'resume.txt', 'tmp_name' => $txtPath, 'error' => UPLOAD_ERR_OK], $allowed, null, false);
    assertSame(null, $res);

    $zipPath = $tmpDir . '/cv.docx';
    $zip = new ZipArchive();
    assertSame(true, $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
    assertSame(true, $zip->addFromString('doc.xml', 'data'));
    assertSame(true, $zip->close());
    $res = UploadedFile::validate(['name' => 'resume.pdf', 'tmp_name' => $zipPath, 'error' => UPLOAD_ERR_OK], $allowed, null, false);
    assertSame('bad_mime', $res);
    $res = UploadedFile::validate(['name' => 'resume.docx', 'tmp_name' => $zipPath, 'error' => UPLOAD_ERR_OK], $allowed, null, false);
    assertSame(null, $res);
});

// ----------------------------------------------------------------- branding

test('branding and bilingual language files are present and in parity', function (): void {
    $en = require BASE_PATH . '/lang/en.php';
    $ar = require BASE_PATH . '/lang/ar.php';
    assertSame(count($en), count($ar), 'language key parity');
    foreach (['brand.tagline', 'brand.part_of', 'footer.ecosystem', 'pages.about_ecosystem_body'] as $key) {
        assertTrue(isset($en[$key]) && isset($ar[$key]), 'missing brand key ' . $key);
    }
    foreach (['jobs.saved_searches', 'jobs.alert_title', 'notifications.type_job_alert', 'nav.saved_searches', 'jobs.salary_min', 'jobs.since_7', 'jobs.sort_match', 'jobs.rss_title', 'jobs.rss_link'] as $key) {
        assertTrue(isset($en[$key]) && isset($ar[$key]), 'missing saved search key ' . $key);
    }
    assertContains('Code Elta6ur', (string) $en['brand.part_of']);
    assertContains('Mohammad Abu Khashreef', (string) $en['pages.about_ecosystem_body']);
});

// ------------------------------------------------------------------- report

// Clean temporary database.
try {
    Database::reset();
    @unlink($tmpDir . '/test.sqlite');
    @unlink($tmpDir . '/cv-ar.docx');
    @unlink($tmpDir . '/empty.txt');
    @rmdir($tmpDir);
} catch (Throwable) {
}

echo "\n";
echo str_repeat('─', 64) . "\n";
printf("Passed: %d   Failed: %d   Skipped: %d\n", $results['pass'], $results['fail'], $results['skip']);
if ($failures !== []) {
    echo "\nFailures:\n";
    foreach ($failures as [$name, $message]) {
        echo " - {$name}: {$message}\n";
    }
}
echo str_repeat('─', 64) . "\n";

exit($results['fail'] === 0 ? 0 : 1);

