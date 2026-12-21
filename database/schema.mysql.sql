-- ============================================================================
-- AI Job Hunter — production schema (MySQL / MariaDB)
-- Part of the Code Elta6ur ecosystem — Developed by Mohammad Abu Khashreef
--
-- All timestamps are UTC. The application writes created_at/updated_at values
-- explicitly so the same SQL also runs on SQLite for local tests.
-- ============================================================================

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    status ENUM('active','suspended','deleted') NOT NULL DEFAULT 'active',
    email_verified_at DATETIME NULL,
    sessions_version INT UNSIGNED NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    last_login_ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_users_role ON users (role);
CREATE INDEX idx_users_status ON users (status);

CREATE TABLE email_verifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (token_hash),
    CONSTRAINT fk_email_verifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    ip_address VARCHAR(45) NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (token_hash),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_sessions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    session_hash CHAR(64) NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    last_seen_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (session_hash),
    CONSTRAINT fk_user_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_user_sessions_user ON user_sessions (user_id);

CREATE TABLE user_profiles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(160) NULL,
    headline VARCHAR(190) NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(40) NULL,
    country CHAR(2) NULL,
    city VARCHAR(120) NULL,
    address VARCHAR(255) NULL,
    linkedin VARCHAR(255) NULL,
    github VARCHAR(255) NULL,
    portfolio VARCHAR(255) NULL,
    summary TEXT NULL,
    years_experience DECIMAL(4,1) NULL,
    expected_salary DECIMAL(12,2) NULL,
    salary_currency CHAR(3) NOT NULL DEFAULT 'USD',
    remote_preference ENUM('remote','hybrid','onsite','any') NOT NULL DEFAULT 'any',
    work_types JSON NULL,
    contract_types JSON NULL,
    work_countries JSON NULL,
    availability VARCHAR(80) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE (user_id),
    CONSTRAINT fk_user_profiles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_experiences (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    company VARCHAR(190) NOT NULL,
    title VARCHAR(190) NOT NULL,
    location VARCHAR(190) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    description TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    CONSTRAINT fk_user_experiences_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_user_experiences_user ON user_experiences (user_id);

CREATE TABLE user_education (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    institution VARCHAR(190) NOT NULL,
    degree VARCHAR(190) NULL,
    field_of_study VARCHAR(190) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    description TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    CONSTRAINT fk_user_education_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_user_education_user ON user_education (user_id);

CREATE TABLE user_skills (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    category ENUM('technical','soft') NOT NULL DEFAULT 'technical',
    level ENUM('beginner','intermediate','advanced','expert') NOT NULL DEFAULT 'intermediate',
    years_experience DECIMAL(4,1) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, name),
    CONSTRAINT fk_user_skills_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_languages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    language VARCHAR(60) NOT NULL,
    proficiency ENUM('A1','A2','B1','B2','C1','C2','native') NOT NULL DEFAULT 'B1',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, language),
    CONSTRAINT fk_user_languages_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_projects (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    description TEXT NULL,
    url VARCHAR(255) NULL,
    tech JSON NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    CONSTRAINT fk_user_projects_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_user_projects_user ON user_projects (user_id);

CREATE TABLE user_certifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    issuer VARCHAR(190) NULL,
    issue_date DATE NULL,
    credential_url VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_certifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_user_certifications_user ON user_certifications (user_id);

CREATE TABLE user_resumes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(190) NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    source ENUM('manual','imported','generated') NOT NULL DEFAULT 'manual',
    file_path VARCHAR(255) NULL,
    original_name VARCHAR(255) NULL,
    content_json JSON NULL,
    template VARCHAR(40) NOT NULL DEFAULT 'classic',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    CONSTRAINT fk_user_resumes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_user_resumes_user ON user_resumes (user_id);

CREATE TABLE job_sources (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(60) NOT NULL,
    name VARCHAR(120) NOT NULL,
    type ENUM('api','rss') NOT NULL DEFAULT 'api',
    adapter VARCHAR(120) NOT NULL,
    base_url VARCHAR(255) NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    config_json JSON NULL,
    last_run_at DATETIME NULL,
    last_status ENUM('ok','error','never') NOT NULL DEFAULT 'never',
    last_error TEXT NULL,
    jobs_collected INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_sources_due ON job_sources (enabled, last_run_at);

CREATE TABLE jobs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    external_id VARCHAR(190) NOT NULL,
    source_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    company VARCHAR(190) NOT NULL,
    company_logo VARCHAR(500) NULL,
    description LONGTEXT NULL,
    requirements LONGTEXT NULL,
    location VARCHAR(255) NULL,
    country CHAR(2) NULL,
    location_scope VARCHAR(120) NULL,
    is_remote ENUM('remote','hybrid','onsite','unknown') NOT NULL DEFAULT 'unknown',
    employment_type VARCHAR(40) NULL,
    experience_level ENUM('internship','entry','junior','mid','senior','lead','executive','unknown') NOT NULL DEFAULT 'unknown',
    category VARCHAR(120) NULL,
    salary_min DECIMAL(12,2) NULL,
    salary_max DECIMAL(12,2) NULL,
    salary_currency CHAR(3) NULL,
    salary_period VARCHAR(20) NULL,
    required_skills JSON NULL,
    tags JSON NULL,
    original_url VARCHAR(700) NOT NULL,
    application_url VARCHAR(700) NULL,
    application_method ENUM('email','api','external','unknown') NOT NULL DEFAULT 'external',
    application_email VARCHAR(190) NULL,
    published_at DATETIME NULL,
    expires_at DATETIME NULL,
    collected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_verified_at DATETIME NULL,
    status ENUM('active','closed','expired','unknown') NOT NULL DEFAULT 'active',
    fingerprint CHAR(64) NOT NULL,
    eligibility_json JSON NULL,
    ai_analysis_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE (fingerprint),
    CONSTRAINT fk_jobs_source FOREIGN KEY (source_id) REFERENCES job_sources (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_jobs_source ON jobs (source_id);
CREATE INDEX idx_jobs_status ON jobs (status);
CREATE INDEX idx_jobs_published ON jobs (published_at);
CREATE INDEX idx_jobs_remote ON jobs (is_remote);
CREATE INDEX idx_jobs_company ON jobs (company);
CREATE INDEX idx_jobs_external ON jobs (source_id, external_id);
CREATE INDEX idx_jobs_status_published ON jobs (status, published_at);
CREATE INDEX idx_jobs_status_collected ON jobs (status, collected_at);
CREATE INDEX idx_jobs_status_remote ON jobs (status, is_remote);
CREATE INDEX idx_jobs_status_country ON jobs (status, country);
CREATE INDEX idx_jobs_status_expires ON jobs (status, expires_at);
CREATE INDEX idx_jobs_status_id ON jobs (status, id);
CREATE INDEX idx_jobs_type ON jobs (employment_type);
CREATE INDEX idx_jobs_level ON jobs (experience_level);
CREATE INDEX idx_jobs_source_status ON jobs (source_id, status);

CREATE TABLE job_skills (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    job_id INT UNSIGNED NOT NULL,
    skill VARCHAR(80) NOT NULL,
    normalized VARCHAR(80) NOT NULL,
    UNIQUE (job_id, normalized),
    CONSTRAINT fk_job_skills_job FOREIGN KEY (job_id) REFERENCES jobs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_job_skills_normalized ON job_skills (normalized);

CREATE TABLE job_match_results (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    job_id INT UNSIGNED NOT NULL,
    score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    breakdown_json JSON NULL,
    matched_skills JSON NULL,
    missing_skills JSON NULL,
    disqualifiers JSON NULL,
    engine VARCHAR(30) NOT NULL DEFAULT 'local',
    computed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, job_id),
    CONSTRAINT fk_match_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_match_job FOREIGN KEY (job_id) REFERENCES jobs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_match_score ON job_match_results (user_id, score);
CREATE INDEX idx_match_user_computed ON job_match_results (user_id, computed_at);

CREATE TABLE job_filters (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    filters_json JSON NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_job_filters_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_job_filters_user ON job_filters (user_id, created_at);

CREATE TABLE applications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    job_id INT UNSIGNED NOT NULL,
    status ENUM('saved','prepared','submitted','confirmed','failed','requires_action','rejected','withdrawn','interview','offer') NOT NULL DEFAULT 'saved',
    match_score TINYINT UNSIGNED NULL,
    resume_id INT UNSIGNED NULL,
    cover_letter LONGTEXT NULL,
    answers_json JSON NULL,
    method VARCHAR(20) NULL,
    submitted_at DATETIME NULL,
    confirmed_at DATETIME NULL,
    external_reference VARCHAR(190) NULL,
    failure_reason TEXT NULL,
    submission_evidence TEXT NULL,
    notes TEXT NULL,
    follow_up_at DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE (user_id, job_id),
    CONSTRAINT fk_applications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_applications_job FOREIGN KEY (job_id) REFERENCES jobs (id) ON DELETE CASCADE,
    CONSTRAINT fk_applications_resume FOREIGN KEY (resume_id) REFERENCES user_resumes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_applications_status ON applications (user_id, status);
CREATE INDEX idx_applications_follow ON applications (follow_up_at);
CREATE INDEX idx_applications_user_updated ON applications (user_id, updated_at);

CREATE TABLE application_documents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id INT UNSIGNED NOT NULL,
    type ENUM('cv','cover_letter','other') NOT NULL DEFAULT 'other',
    format ENUM('pdf','docx','txt') NOT NULL DEFAULT 'pdf',
    file_path VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_application_documents_app FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE application_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    action VARCHAR(40) NOT NULL,
    status VARCHAR(30) NOT NULL,
    message TEXT NULL,
    response_snippet TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_application_logs_app FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE,
    CONSTRAINT fk_application_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_application_logs_app ON application_logs (application_id);

CREATE TABLE application_answers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id INT UNSIGNED NOT NULL,
    question VARCHAR(500) NOT NULL,
    answer TEXT NULL,
    source ENUM('profile','draft','user') NOT NULL DEFAULT 'draft',
    needs_user_input TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_application_answers_app FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ai_providers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(60) NOT NULL,
    name VARCHAR(120) NOT NULL,
    type ENUM('openai_compatible','local','custom') NOT NULL DEFAULT 'openai_compatible',
    base_url VARCHAR(255) NULL,
    default_model VARCHAR(120) NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    is_builtin TINYINT(1) NOT NULL DEFAULT 1,
    description TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_ai_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    provider_slug VARCHAR(60) NOT NULL DEFAULT 'local',
    base_url VARCHAR(255) NULL,
    model VARCHAR(120) NULL,
    api_key_encrypted TEXT NULL,
    consent_share_data TINYINT(1) NOT NULL DEFAULT 0,
    last_test_at DATETIME NULL,
    last_test_status VARCHAR(30) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE (user_id),
    CONSTRAINT fk_user_ai_settings_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auto_apply_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    mode ENUM('assisted','automatic') NOT NULL DEFAULT 'assisted',
    min_match_score TINYINT UNSIGNED NOT NULL DEFAULT 75,
    allowed_job_types JSON NULL,
    allowed_countries JSON NULL,
    max_per_day TINYINT UNSIGNED NOT NULL DEFAULT 5,
    excluded_companies JSON NULL,
    excluded_sources JSON NULL,
    min_salary DECIMAL(12,2) NULL,
    only_verified_remote TINYINT(1) NOT NULL DEFAULT 0,
    auto_generate_cv TINYINT(1) NOT NULL DEFAULT 1,
    auto_generate_cover_letter TINYINT(1) NOT NULL DEFAULT 1,
    auto_submit TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE (user_id),
    CONSTRAINT fk_auto_apply_settings_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    locale VARCHAR(5) NOT NULL DEFAULT 'en',
    theme ENUM('light','dark','system') NOT NULL DEFAULT 'light',
    email_notifications TINYINT(1) NOT NULL DEFAULT 1,
    notify_new_matches TINYINT(1) NOT NULL DEFAULT 1,
    notify_application_status TINYINT(1) NOT NULL DEFAULT 1,
    timezone VARCHAR(60) NOT NULL DEFAULT 'UTC',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE (user_id),
    CONSTRAINT fk_user_settings_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(40) NOT NULL,
    title VARCHAR(190) NOT NULL,
    body TEXT NULL,
    link VARCHAR(255) NULL,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_notifications_user_read ON notifications (user_id, read_at);
CREATE INDEX idx_notifications_user_created ON notifications (user_id, created_at);
CREATE INDEX idx_notifications_user_type ON notifications (user_id, type, created_at);

CREATE TABLE cron_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    task VARCHAR(80) NOT NULL,
    status ENUM('running','success','failed','skipped') NOT NULL DEFAULT 'running',
    processed INT UNSIGNED NOT NULL DEFAULT 0,
    message TEXT NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_cron_logs_task ON cron_logs (task, started_at);
CREATE INDEX idx_cron_logs_status ON cron_logs (status, started_at);

CREATE TABLE queue_jobs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(40) NOT NULL DEFAULT 'default',
    type VARCHAR(80) NOT NULL,
    payload LONGTEXT NULL,
    available_at DATETIME NOT NULL,
    reserved_at DATETIME NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts INT UNSIGNED NOT NULL DEFAULT 3,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_queue_available ON queue_jobs (queue, available_at);

CREATE TABLE failed_jobs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(40) NOT NULL,
    type VARCHAR(80) NOT NULL,
    payload LONGTEXT NULL,
    error TEXT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 1,
    failed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_queue (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    to_email VARCHAR(190) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body_html LONGTEXT NULL,
    body_text LONGTEXT NULL,
    status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    last_error TEXT NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_email_queue_status ON email_queue (status, created_at);

CREATE TABLE audit_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    entity VARCHAR(60) NULL,
    entity_id VARCHAR(60) NULL,
    ip VARCHAR(45) NULL,
    meta_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_audit_logs_action ON audit_logs (action, created_at);

CREATE TABLE rate_limits (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    key_hash CHAR(64) NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 1,
    window_start INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE system_settings (
    setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
    value TEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_locks (
    lock_name VARCHAR(80) NOT NULL PRIMARY KEY,
    owner VARCHAR(120) NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
