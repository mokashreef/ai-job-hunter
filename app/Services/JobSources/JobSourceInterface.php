<?php
declare(strict_types=1);

namespace App\Services\JobSources;

interface JobSourceInterface
{
    public function getSourceName(): string;

    /**
     * Fetch raw records from the provider. Must throw SourceException on failure.
     * @param array $config Source-specific configuration from job_sources.config_json
     * @return array<int,array<string,mixed>>
     */
    public function fetchJobs(array $config = []): array;

    /**
     * Map a raw provider record to the normalized job shape. Return null when
     * the record is missing the minimum data needed to be a real job.
     * @param array<string,mixed> $raw
     * @return array<string,mixed>|null
     */
    public function normalizeJob(array $raw): ?array;

    /** @param array<string,mixed> $job */
    public function validateJob(array $job): bool;
}
