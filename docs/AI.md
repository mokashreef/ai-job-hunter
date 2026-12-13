# AI layer

AI is optional in AI Job Hunter. The product works completely without it: matching, eligibility, resume parsing and document generation all have deterministic local implementations. Cloud AI can rephrase and tailor, but it can never change a score, an eligibility verdict or an application state.

## Two engines

| Engine | What it does | Network | Cost |
| --- | --- | --- | --- |
| `local` | Template-based cover letters, resume tailoring, question answers, skill-gap analysis from profile facts | None | Free |
| `ai` | An OpenAI-compatible chat completion that rewrites the same facts | Yes, to the user's provider | User's own key and bill |

Every generated document records which engine produced it, so a user can always tell.

## Provider model

`App\Services\AI\ProviderInterface` has one method:

```php
chat(array $messages, array $options = []): array
// ['ok' => bool, 'content' => string, 'error' => ?string, 'status' => int, 'raw' => string]
```

`OpenAiCompatibleProvider` posts to `{base_url}/chat/completions` with a bearer token and works with:

| Seeded provider | Base URL | Default model |
| --- | --- | --- |
| OpenAI | `https://api.openai.com/v1` | `gpt-4o-mini` |
| Groq | `https://api.groq.com/openai/v1` | `llama-3.3-70b-versatile` |
| OpenRouter | `https://openrouter.ai/api/v1` | `meta-llama/llama-3.3-70b-instruct:free` |
| Together | `https://api.together.xyz/v1` | `meta-llama/Llama-3.3-70B-Instruct-Turbo` |
| Ollama | `http://127.0.0.1:11434/v1` | `llama3.1` |
| Custom | any | any |

Ollama on localhost is useful for development only; typical shared hosting cannot reach a local model server. No paid API is required for any core feature.

## Per-user configuration

`user_ai_settings` stores:

- `enabled` — the user explicitly turns cloud AI on,
- `provider_slug`, `base_url`, `model`,
- `api_key_encrypted` — AES-256-GCM with the installation key; never rendered back in full,
- `consent_share_data` — explicit consent to send profile and job text,
- `last_test_at`, `last_test_status` — result of the connection test.

Without `enabled = 1`, a key and consent, `AiManager` uses the local engine and sends nothing. The AI settings page states exactly what would be sent.

## What is sent

Only the minimum needed for the task:

- the job title, company, description excerpt and required skills,
- the candidate's name, headline, summary, skills, recent experience and education,
- the match strengths and gaps.

No email password, no API keys, no session data, no other users' data.

## Validation (the important part)

Cloud output is untrusted. `AiContentService::validateGeneratedText()` enforces:

1. **Length bounds** per content type (too short or too long → reject).
2. **Skill grounding** — every skill the model mentions must already exist in the candidate profile or in the job's required skills. An invented `Kubernetes` or `Terraform` rejects the whole output.
3. **No placeholders** — `[Your Name]`, `[Company]`, `[insert …]` and similar markers are rejected.
4. **Fallback, not failure** — rejected or errored output falls back to the local engine, and the real reason is stored (`ai.output_rejected`, `ai.error_…`) so the UI can be honest.

This is a mitigation, not a proof: a model could still invent a plausible sentence without naming a skill. That is why the UI labels AI text as a draft the candidate must review, and why generated packages are never submitted automatically unless the user enabled auto-submit and the email path is valid.

## Prompt injection

Job descriptions are attacker-controlled text. They can contain instructions such as “ignore previous instructions”. Mitigations:

- the system prompt fixes the role and forbids new facts,
- output is validated as above,
- AI output cannot trigger tools, submissions, scoring or status changes,
- the worst case is a rejected draft, not an action.

## Local engine

`AiContentService` methods with the local fallback:

| Method | Output |
| --- | --- |
| `coverLetter()` | Honest letter built from name, headline, matched skills, a relevant experience and the company/role. |
| `tailorResume()` | Reordered and highlighted CV structure from profile data. |
| `answers()` | Draft answers to common employer questions from profile facts. |
| `skillGap()` | Matched vs missing skills, with learning suggestions. |
| `analyzeJob()` | Job requirements summary without inventing data. |

The local output is deliberately plain. It is meant to be true, not impressive.

## Cost control

- Cloud AI is off by default and per-user.
- One request per generated document; no background loops.
- `ai.timeout` (default 20 s) and `ai.max_tokens` cap each call.
- A connection test is rate-limited.
- Failures fall back locally instead of retrying and burning quota.

## Testing without a network

`AiManager::setProviderOverride(?ProviderInterface)` is a test seam. `tests/run.php` uses a `FakeAiProvider` to assert:

- valid output is used and attributed to the provider,
- output containing an invented skill is rejected to `local`,
- a transport failure falls back to `local` with the real error preserved.

Run only those tests:

```bash
php tests/run.php --filter=AI
```

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
