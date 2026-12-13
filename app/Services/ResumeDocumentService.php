<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\Documents\DocxWriter;
use App\Services\Documents\PdfWriter;
use App\Support\Text;

/**
 * Renders a structured resume (from the candidate profile) into PDF, DOCX and
 * plain text. PDF uses built-in fonts (Latin only); DOCX is used automatically
 * for Arabic or other non-Latin content.
 */
final class ResumeDocumentService
{
    /** @param array<string,mixed> $bundle ProfileService::load() result */
    public static function build(array $bundle, array $overrides = []): array
    {
        $content = AiContentService::buildResumeStructure($bundle);
        if (isset($overrides['summary']) && trim((string) $overrides['summary']) !== '') {
            $content['summary'] = trim((string) $overrides['summary']);
        }
        if (isset($overrides['headline']) && trim((string) $overrides['headline']) !== '') {
            $content['header']['headline'] = trim((string) $overrides['headline']);
        }
        return $content;
    }

    public static function hasNonLatin(array $content): bool
    {
        return !PdfWriter::supports(self::toText($content));
    }

    public static function preferredFormat(array $content): string
    {
        return self::hasNonLatin($content) ? 'docx' : 'pdf';
    }

    public static function toText(array $content): string
    {
        $h = $content['header'] ?? [];
        $lines = [];
        $lines[] = (string) ($h['name'] ?? 'Resume');
        if (!empty($h['headline'])) {
            $lines[] = (string) $h['headline'];
        }
        $contact = array_values(array_filter([
            (string) ($h['email'] ?? ''),
            (string) ($h['phone'] ?? ''),
            (string) ($h['location'] ?? ''),
            (string) ($h['linkedin'] ?? ''),
            (string) ($h['github'] ?? ''),
            (string) ($h['portfolio'] ?? ''),
        ]));
        if ($contact !== []) {
            $lines[] = implode('  |  ', $contact);
        }
        $lines[] = '';
        if (!empty($content['summary'])) {
            $lines[] = 'PROFESSIONAL SUMMARY';
            $lines[] = (string) $content['summary'];
            $lines[] = '';
        }
        $technical = $content['skills']['technical'] ?? [];
        $soft = $content['skills']['soft'] ?? [];
        if ($technical !== [] || $soft !== []) {
            $lines[] = 'SKILLS';
            if ($technical !== []) {
                $lines[] = 'Technical: ' . implode(', ', self::skillNames($technical));
            }
            if ($soft !== []) {
                $lines[] = 'Soft skills: ' . implode(', ', self::skillNames($soft));
            }
            $lines[] = '';
        }
        if (!empty($content['experience'])) {
            $lines[] = 'EXPERIENCE';
            foreach ($content['experience'] as $job) {
                $period = self::period((string) ($job['start_date'] ?? ''), (string) ($job['end_date'] ?? ''), (bool) ($job['is_current'] ?? false));
                $lines[] = trim((string) ($job['title'] ?? '') . ' — ' . (string) ($job['company'] ?? ''))
                    . ($period !== '' ? ' (' . $period . ')' : '');
                if (!empty($job['location'])) {
                    $lines[] = (string) $job['location'];
                }
                foreach (self::descriptionBullets((string) ($job['description'] ?? '')) as $bullet) {
                    $lines[] = '• ' . $bullet;
                }
                $lines[] = '';
            }
        }
        if (!empty($content['education'])) {
            $lines[] = 'EDUCATION';
            foreach ($content['education'] as $edu) {
                $period = self::period((string) ($edu['start_date'] ?? ''), (string) ($edu['end_date'] ?? ''), false);
                $lines[] = trim((string) ($edu['degree'] ?? '') . ' ' . (string) ($edu['field'] ?? '') . ' — ' . (string) ($edu['institution'] ?? ''))
                    . ($period !== '' ? ' (' . $period . ')' : '');
                if (!empty($edu['description'])) {
                    $lines[] = (string) $edu['description'];
                }
                $lines[] = '';
            }
        }
        if (!empty($content['projects'])) {
            $lines[] = 'PROJECTS';
            foreach ($content['projects'] as $project) {
                $lines[] = (string) ($project['name'] ?? '') . (!empty($project['url']) ? ' — ' . (string) $project['url'] : '');
                if (!empty($project['description'])) {
                    $lines[] = (string) $project['description'];
                }
                if (!empty($project['tech'])) {
                    $lines[] = 'Tech: ' . implode(', ', array_map('strval', (array) $project['tech']));
                }
                $lines[] = '';
            }
        }
        if (!empty($content['certifications'])) {
            $lines[] = 'CERTIFICATIONS';
            foreach ($content['certifications'] as $cert) {
                $lines[] = '• ' . trim((string) ($cert['name'] ?? '') . (!empty($cert['issuer']) ? ' — ' . (string) $cert['issuer'] : '') . (!empty($cert['issue_date']) ? ' (' . self::month((string) $cert['issue_date']) . ')' : ''));
            }
            $lines[] = '';
        }
        if (!empty($content['languages'])) {
            $lines[] = 'LANGUAGES';
            $lines[] = implode(', ', array_map(static fn (array $l): string => trim((string) ($l['language'] ?? '') . (!empty($l['proficiency']) ? ' (' . strtoupper((string) $l['proficiency']) . ')' : '')), $content['languages']));
            $lines[] = '';
        }
        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? implode("\n", $lines));
    }

    public static function toPdf(array $content): string
    {
        $text = self::toText($content);
        if (!PdfWriter::supports($text)) {
            throw new \DomainException('pdf_non_latin');
        }
        $header = $content['header'] ?? [];
        $pdf = new PdfWriter(trim((string) ($header['name'] ?? 'Resume')) . ' — Resume');
        $pdf->title((string) ($header['name'] ?? 'Resume'), 21);
        if (!empty($header['headline'])) {
            $pdf->text((string) $header['headline'], 11, false);
            $pdf->spacing(2);
        }
        $contact = array_values(array_filter([
            (string) ($header['email'] ?? ''),
            (string) ($header['phone'] ?? ''),
            (string) ($header['location'] ?? ''),
            (string) ($header['linkedin'] ?? ''),
            (string) ($header['github'] ?? ''),
            (string) ($header['portfolio'] ?? ''),
        ]));
        if ($contact !== []) {
            $pdf->text(implode('  |  ', $contact), 8.5, false);
        }
        $pdf->spacing(4);

        if (!empty($content['summary'])) {
            $pdf->heading('PROFESSIONAL SUMMARY', 10.5);
            $pdf->text((string) $content['summary'], 9.5);
            $pdf->spacing(2);
        }

        $technical = self::skillNames($content['skills']['technical'] ?? []);
        $soft = self::skillNames($content['skills']['soft'] ?? []);
        if ($technical !== [] || $soft !== []) {
            $pdf->heading('SKILLS', 10.5);
            if ($technical !== []) {
                $pdf->text('Technical: ' . implode(', ', $technical), 9.5);
            }
            if ($soft !== []) {
                $pdf->text('Soft skills: ' . implode(', ', $soft), 9.5);
            }
            $pdf->spacing(2);
        }

        if (!empty($content['experience'])) {
            $pdf->heading('EXPERIENCE', 10.5);
            foreach ($content['experience'] as $job) {
                $period = self::period((string) ($job['start_date'] ?? ''), (string) ($job['end_date'] ?? ''), (bool) ($job['is_current'] ?? false));
                $pdf->twoColumns(trim((string) ($job['title'] ?? '') . ' — ' . (string) ($job['company'] ?? '')), $period, 9.8, true);
                if (!empty($job['location'])) {
                    $pdf->text((string) $job['location'], 8.5);
                }
                $bullets = self::descriptionBullets((string) ($job['description'] ?? ''));
                if ($bullets !== []) {
                    $pdf->bullets($bullets, 9.3);
                }
                $pdf->spacing(3);
            }
        }

        if (!empty($content['education'])) {
            $pdf->heading('EDUCATION', 10.5);
            foreach ($content['education'] as $edu) {
                $period = self::period((string) ($edu['start_date'] ?? ''), (string) ($edu['end_date'] ?? ''), false);
                $pdf->twoColumns(trim((string) ($edu['degree'] ?? '') . ' ' . (string) ($edu['field'] ?? '')), $period, 9.8, true);
                $pdf->text((string) ($edu['institution'] ?? ''), 9.3);
                if (!empty($edu['description'])) {
                    $pdf->text((string) $edu['description'], 9.0);
                }
                $pdf->spacing(2);
            }
        }

        if (!empty($content['projects'])) {
            $pdf->heading('PROJECTS', 10.5);
            foreach ($content['projects'] as $project) {
                $pdf->text((string) ($project['name'] ?? '') . (!empty($project['url']) ? ' — ' . (string) $project['url'] : ''), 9.8, true);
                if (!empty($project['description'])) {
                    $pdf->text((string) $project['description'], 9.3);
                }
                if (!empty($project['tech'])) {
                    $pdf->text('Tech: ' . implode(', ', array_map('strval', (array) $project['tech'])), 8.8);
                }
                $pdf->spacing(2);
            }
        }

        if (!empty($content['certifications'])) {
            $pdf->heading('CERTIFICATIONS', 10.5);
            $items = [];
            foreach ($content['certifications'] as $cert) {
                $items[] = trim((string) ($cert['name'] ?? '') . (!empty($cert['issuer']) ? ' — ' . (string) $cert['issuer'] : '') . (!empty($cert['issue_date']) ? ' (' . self::month((string) $cert['issue_date']) . ')' : ''));
            }
            $pdf->bullets($items, 9.3);
        }

        if (!empty($content['languages'])) {
            $pdf->heading('LANGUAGES', 10.5);
            $pdf->text(implode(', ', array_map(static fn (array $l): string => trim((string) ($l['language'] ?? '') . (!empty($l['proficiency']) ? ' (' . strtoupper((string) $l['proficiency']) . ')' : '')), $content['languages'])), 9.5);
        }

        return $pdf->build();
    }

    public static function toDocx(array $content): string
    {
        $header = $content['header'] ?? [];
        $rtl = !PdfWriter::supports((string) ($header['name'] ?? '') . ' ' . (string) ($content['summary'] ?? ''));
        $doc = new DocxWriter(trim((string) ($header['name'] ?? 'Resume')) . ' — Resume');
        $doc->setRtl($rtl);
        $doc->add((string) ($header['name'] ?? 'Resume'), 'Title', true);
        if (!empty($header['headline'])) {
            $doc->add((string) $header['headline'], 'Normal', false);
        }
        $contact = array_values(array_filter([
            (string) ($header['email'] ?? ''),
            (string) ($header['phone'] ?? ''),
            (string) ($header['location'] ?? ''),
            (string) ($header['linkedin'] ?? ''),
            (string) ($header['github'] ?? ''),
            (string) ($header['portfolio'] ?? ''),
        ]));
        if ($contact !== []) {
            $doc->add(implode('  |  ', $contact), 'Normal', false);
        }

        if (!empty($content['summary'])) {
            $doc->add('PROFESSIONAL SUMMARY', 'Heading1', true);
            $doc->add((string) $content['summary']);
        }
        $technical = self::skillNames($content['skills']['technical'] ?? []);
        $soft = self::skillNames($content['skills']['soft'] ?? []);
        if ($technical !== [] || $soft !== []) {
            $doc->add('SKILLS', 'Heading1', true);
            if ($technical !== []) {
                $doc->add('Technical: ' . implode(', ', $technical));
            }
            if ($soft !== []) {
                $doc->add('Soft skills: ' . implode(', ', $soft));
            }
        }
        if (!empty($content['experience'])) {
            $doc->add('EXPERIENCE', 'Heading1', true);
            foreach ($content['experience'] as $job) {
                $period = self::period((string) ($job['start_date'] ?? ''), (string) ($job['end_date'] ?? ''), (bool) ($job['is_current'] ?? false));
                $doc->add(trim((string) ($job['title'] ?? '') . ' — ' . (string) ($job['company'] ?? '')) . ($period !== '' ? '  |  ' . $period : ''), 'Heading2', true);
                if (!empty($job['location'])) {
                    $doc->add((string) $job['location']);
                }
                foreach (self::descriptionBullets((string) ($job['description'] ?? '')) as $bullet) {
                    $doc->bullet($bullet);
                }
            }
        }
        if (!empty($content['education'])) {
            $doc->add('EDUCATION', 'Heading1', true);
            foreach ($content['education'] as $edu) {
                $period = self::period((string) ($edu['start_date'] ?? ''), (string) ($edu['end_date'] ?? ''), false);
                $doc->add(trim((string) ($edu['degree'] ?? '') . ' ' . (string) ($edu['field'] ?? '')) . ($period !== '' ? '  |  ' . $period : ''), 'Heading2', true);
                $doc->add((string) ($edu['institution'] ?? ''));
                if (!empty($edu['description'])) {
                    $doc->add((string) $edu['description']);
                }
            }
        }
        if (!empty($content['projects'])) {
            $doc->add('PROJECTS', 'Heading1', true);
            foreach ($content['projects'] as $project) {
                $doc->add(trim((string) ($project['name'] ?? '') . (!empty($project['url']) ? ' — ' . (string) $project['url'] : '')), 'Heading2', true);
                if (!empty($project['description'])) {
                    $doc->add((string) $project['description']);
                }
                if (!empty($project['tech'])) {
                    $doc->add('Tech: ' . implode(', ', array_map('strval', (array) $project['tech'])));
                }
            }
        }
        if (!empty($content['certifications'])) {
            $doc->add('CERTIFICATIONS', 'Heading1', true);
            foreach ($content['certifications'] as $cert) {
                $doc->bullet(trim((string) ($cert['name'] ?? '') . (!empty($cert['issuer']) ? ' — ' . (string) $cert['issuer'] : '') . (!empty($cert['issue_date']) ? ' (' . self::month((string) $cert['issue_date']) . ')' : '')));
            }
        }
        if (!empty($content['languages'])) {
            $doc->add('LANGUAGES', 'Heading1', true);
            $doc->add(implode(', ', array_map(static fn (array $l): string => trim((string) ($l['language'] ?? '') . (!empty($l['proficiency']) ? ' (' . strtoupper((string) $l['proficiency']) . ')' : '')), $content['languages'])));
        }
        return $doc->build();
    }

    /** @param array<int,array<string,mixed>> $skills */
    private static function skillNames(array $skills): array
    {
        $out = [];
        foreach ($skills as $skill) {
            $name = is_array($skill) ? (string) ($skill['name'] ?? '') : (string) $skill;
            if ($name !== '') {
                $out[] = $name;
            }
        }
        return $out;
    }

    /** @return string[] */
    private static function descriptionBullets(string $description): array
    {
        $description = trim($description);
        if ($description === '') {
            return [];
        }
        $lines = preg_split('/\n+/', $description) ?: [];
        $bullets = [];
        foreach ($lines as $line) {
            $line = trim(preg_replace('/^[\-\*•\d.)\s]+/u', '', $line) ?? $line);
            if ($line !== '') {
                $bullets[] = Text::inline($line, 500);
            }
        }
        return array_slice($bullets, 0, 10);
    }

    public static function month(?string $date): string
    {
        if (!$date) {
            return '';
        }
        $ts = strtotime($date);
        return $ts === false ? (string) $date : date('M Y', $ts);
    }

    public static function period(string $start, string $end, bool $current): string
    {
        $from = self::month($start);
        $to = $current ? __('resume.present') : self::month($end);
        if ($from === '' && $to === '') {
            return '';
        }
        if ($from === '') {
            return $to;
        }
        if ($to === '') {
            return $from;
        }
        return $from . ' – ' . $to;
    }
}
