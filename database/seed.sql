-- Built-in job sources. Adapters live in app/Services/JobSources/.
-- Sources are enabled only when their terms permit free API access with attribution.
INSERT INTO job_sources (slug, name, type, adapter, base_url, enabled, config_json, last_status, created_at) VALUES
('remotive', 'Remotive', 'api', 'RemotiveAdapter', 'https://remotive.com/api/remote-jobs', 1, '{"limit":100,"attribution":"https://remotive.com"}', 'never', CURRENT_TIMESTAMP),
('arbeitnow', 'Arbeitnow', 'api', 'ArbeitnowAdapter', 'https://www.arbeitnow.com/api/job-board-api', 1, '{"pages":1}', 'never', CURRENT_TIMESTAMP),
('himalayas', 'Himalayas', 'api', 'HimalayasAdapter', 'https://himalayas.app/jobs/api', 1, '{"limit":100}', 'never', CURRENT_TIMESTAMP),
('remoteok', 'Remote OK', 'api', 'RemoteOkAdapter', 'https://remoteok.com/api', 1, '{"limit":200,"attribution":"https://remoteok.com"}', 'never', CURRENT_TIMESTAMP),
('greenhouse', 'Greenhouse (public boards)', 'api', 'GreenhouseAdapter', 'https://boards-api.greenhouse.io/v1/boards', 1, '{"boards":["gitlab","figma","discord","airtable","stripe"]}', 'never', CURRENT_TIMESTAMP),
('lever', 'Lever (public postings)', 'api', 'LeverAdapter', 'https://api.lever.co/v0/postings', 0, '{"companies":[]}', 'never', CURRENT_TIMESTAMP),
('jobicy', 'Jobicy', 'api', 'JobicyAdapter', 'https://jobicy.com/api/v2/remote-jobs', 1, '{"count":50,"attribution":"https://jobicy.com"}', 'never', CURRENT_TIMESTAMP),
('weworkremotely', 'We Work Remotely (RSS)', 'rss', 'RssAdapter', 'https://weworkremotely.com/remote-jobs.rss', 1, '{"url":"https://weworkremotely.com/remote-jobs.rss","limit":100,"attribution":"https://weworkremotely.com"}', 'never', CURRENT_TIMESTAMP);

INSERT INTO ai_providers (slug, name, type, base_url, default_model, enabled, is_builtin, description, created_at) VALUES
('local', 'Local analysis engine', 'local', NULL, NULL, 1, 1, 'Deterministic, offline analysis. No data leaves your server. Always available.', CURRENT_TIMESTAMP),
('openai', 'OpenAI', 'openai_compatible', 'https://api.openai.com/v1', 'gpt-4o-mini', 1, 1, 'Requires your own API key. Paid account; free tiers/limits can change.', CURRENT_TIMESTAMP),
('groq', 'Groq', 'openai_compatible', 'https://api.groq.com/openai/v1', 'llama-3.3-70b-versatile', 1, 1, 'Requires your own API key. Has offered a free tier; check current terms.', CURRENT_TIMESTAMP),
('openrouter', 'OpenRouter', 'openai_compatible', 'https://openrouter.ai/api/v1', 'meta-llama/llama-3.3-70b-instruct:free', 1, 1, 'Requires your own API key. Some :free models are available; limits can change.', CURRENT_TIMESTAMP),
('together', 'Together AI', 'openai_compatible', 'https://api.together.xyz/v1', 'meta-llama/Llama-3.3-70B-Instruct-Turbo', 1, 1, 'Requires your own API key. Free tiers/limits can change.', CURRENT_TIMESTAMP),
('ollama', 'Ollama (localhost)', 'local', 'http://127.0.0.1:11434/v1', 'llama3.1', 1, 1, 'Local OpenAI-compatible server for development. Not reachable from typical shared hosting.', CURRENT_TIMESTAMP),
('custom', 'Custom OpenAI-compatible endpoint', 'custom', NULL, NULL, 1, 1, 'Any endpoint that implements POST /chat/completions.', CURRENT_TIMESTAMP);

INSERT INTO system_settings (setting_key, value, updated_at) VALUES
('site_name', 'AI Job Hunter', CURRENT_TIMESTAMP),
('registration_open', '1', CURRENT_TIMESTAMP),
('maintenance_mode', '0', CURRENT_TIMESTAMP),
('email_verification_required', '1', CURRENT_TIMESTAMP),
('job_retention_days', '60', CURRENT_TIMESTAMP),
('max_applications_per_day', '5', CURRENT_TIMESTAMP);
