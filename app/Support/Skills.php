<?php
declare(strict_types=1);

namespace App\Support;

final class Skills
{
    /** @var array<string,array{display:string,aliases:string[]}>|null */
    private static ?array $catalog = null;

    /** @return array<string,array{display:string,aliases:string[]}> */
    public static function catalog(): array
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }
        self::$catalog = [
            'php' => ['display' => 'PHP', 'aliases' => ['php', 'php8', 'php 8']],
            'laravel' => ['display' => 'Laravel', 'aliases' => ['laravel']],
            'symfony' => ['display' => 'Symfony', 'aliases' => ['symfony']],
            'wordpress' => ['display' => 'WordPress', 'aliases' => ['wordpress', 'wp plugin', 'woocommerce']],
            'javascript' => ['display' => 'JavaScript', 'aliases' => ['javascript', 'js', 'ecmascript', 'es6']],
            'typescript' => ['display' => 'TypeScript', 'aliases' => ['typescript', 'ts']],
            'react' => ['display' => 'React', 'aliases' => ['react', 'react.js', 'reactjs']],
            'nextjs' => ['display' => 'Next.js', 'aliases' => ['next.js', 'nextjs', 'next js']],
            'vue' => ['display' => 'Vue.js', 'aliases' => ['vue', 'vue.js', 'vuejs', 'nuxt']],
            'angular' => ['display' => 'Angular', 'aliases' => ['angular', 'angularjs']],
            'svelte' => ['display' => 'Svelte', 'aliases' => ['svelte', 'sveltekit']],
            'nodejs' => ['display' => 'Node.js', 'aliases' => ['node.js', 'nodejs', 'node js', 'node']],
            'express' => ['display' => 'Express', 'aliases' => ['express.js', 'expressjs', 'express']],
            'nestjs' => ['display' => 'NestJS', 'aliases' => ['nestjs', 'nest.js']],
            'python' => ['display' => 'Python', 'aliases' => ['python', 'python3']],
            'django' => ['display' => 'Django', 'aliases' => ['django']],
            'flask' => ['display' => 'Flask', 'aliases' => ['flask']],
            'fastapi' => ['display' => 'FastAPI', 'aliases' => ['fastapi']],
            'java' => ['display' => 'Java', 'aliases' => ['java', 'java 17', 'jvm']],
            'spring' => ['display' => 'Spring', 'aliases' => ['spring boot', 'springboot', 'spring framework']],
            'dotnet' => ['display' => '.NET', 'aliases' => ['.net', 'dotnet', 'asp.net', 'c#', 'csharp']],
            'golang' => ['display' => 'Go', 'aliases' => ['golang']],
            'rust' => ['display' => 'Rust', 'aliases' => ['rust']],
            'ruby' => ['display' => 'Ruby', 'aliases' => ['ruby', 'rails', 'ruby on rails']],
            'kotlin' => ['display' => 'Kotlin', 'aliases' => ['kotlin']],
            'swift' => ['display' => 'Swift', 'aliases' => ['swift', 'swiftui']],
            'flutter' => ['display' => 'Flutter', 'aliases' => ['flutter', 'dart']],
            'reactnative' => ['display' => 'React Native', 'aliases' => ['react native', 'react-native']],
            'html' => ['display' => 'HTML', 'aliases' => ['html', 'html5']],
            'css' => ['display' => 'CSS', 'aliases' => ['css', 'css3', 'scss', 'sass', 'less']],
            'tailwind' => ['display' => 'Tailwind CSS', 'aliases' => ['tailwind', 'tailwindcss']],
            'bootstrap' => ['display' => 'Bootstrap', 'aliases' => ['bootstrap']],
            'accessibility' => ['display' => 'Accessibility (WCAG)', 'aliases' => ['wcag', 'accessibility', 'a11y']],
            'sql' => ['display' => 'SQL', 'aliases' => ['sql', 't-sql', 'pl/sql']],
            'mysql' => ['display' => 'MySQL', 'aliases' => ['mysql', 'mariadb']],
            'postgresql' => ['display' => 'PostgreSQL', 'aliases' => ['postgresql', 'postgres', 'pgsql']],
            'sqlite' => ['display' => 'SQLite', 'aliases' => ['sqlite']],
            'mongodb' => ['display' => 'MongoDB', 'aliases' => ['mongodb', 'mongo']],
            'redis' => ['display' => 'Redis', 'aliases' => ['redis']],
            'elasticsearch' => ['display' => 'Elasticsearch', 'aliases' => ['elasticsearch', 'opensearch', 'elastic search']],
            'graphql' => ['display' => 'GraphQL', 'aliases' => ['graphql']],
            'restapi' => ['display' => 'REST APIs', 'aliases' => ['rest api', 'restful', 'rest apis', 'api development']],
            'docker' => ['display' => 'Docker', 'aliases' => ['docker', 'dockerize']],
            'kubernetes' => ['display' => 'Kubernetes', 'aliases' => ['kubernetes', 'k8s']],
            'aws' => ['display' => 'AWS', 'aliases' => ['aws', 'amazon web services', 'ec2', 's3', 'lambda']],
            'azure' => ['display' => 'Azure', 'aliases' => ['azure', 'microsoft azure']],
            'gcp' => ['display' => 'Google Cloud', 'aliases' => ['gcp', 'google cloud', 'bigquery']],
            'terraform' => ['display' => 'Terraform', 'aliases' => ['terraform']],
            'ansible' => ['display' => 'Ansible', 'aliases' => ['ansible']],
            'jenkins' => ['display' => 'Jenkins', 'aliases' => ['jenkins']],
            'githubactions' => ['display' => 'GitHub Actions', 'aliases' => ['github actions', 'github workflows']],
            'cicd' => ['display' => 'CI/CD', 'aliases' => ['ci/cd', 'continuous integration', 'continuous delivery', 'gitlab ci']],
            'linux' => ['display' => 'Linux', 'aliases' => ['linux', 'ubuntu', 'debian', 'centos', 'unix']],
            'nginx' => ['display' => 'Nginx', 'aliases' => ['nginx']],
            'apache' => ['display' => 'Apache', 'aliases' => ['apache', 'litespeed']],
            'git' => ['display' => 'Git', 'aliases' => ['git', 'github', 'gitlab', 'bitbucket']],
            'jira' => ['display' => 'Jira', 'aliases' => ['jira', 'confluence']],
            'agile' => ['display' => 'Agile', 'aliases' => ['agile', 'scrum', 'kanban', 'sprint planning']],
            'figma' => ['display' => 'Figma', 'aliases' => ['figma', 'sketch', 'adobe xd']],
            'uiux' => ['display' => 'UI/UX Design', 'aliases' => ['ui/ux', 'ux design', 'ui design', 'user experience', 'user interface']],
            'seo' => ['display' => 'SEO', 'aliases' => ['seo', 'search engine optimization', 'semrush', 'ahrefs']],
            'digitalmarketing' => ['display' => 'Digital Marketing', 'aliases' => ['digital marketing', 'google ads', 'google analytics', 'facebook ads', 'meta ads', 'email marketing']],
            'content' => ['display' => 'Content Writing', 'aliases' => ['content writing', 'copywriting', 'technical writing', 'content creation']],
            'sales' => ['display' => 'Sales', 'aliases' => ['sales', 'business development', 'lead generation', 'account executive']],
            'customersupport' => ['display' => 'Customer Support', 'aliases' => ['customer support', 'customer service', 'customer success', 'help desk']],
            'accounting' => ['display' => 'Accounting', 'aliases' => ['accounting', 'bookkeeping', 'accounts payable', 'payroll']],
            'finance' => ['display' => 'Finance', 'aliases' => ['finance', 'financial analysis', 'financial modeling', 'fp&a']],
            'excel' => ['display' => 'Excel', 'aliases' => ['excel', 'spreadsheets', 'google sheets', 'vlookup']],
            'dataanalysis' => ['display' => 'Data Analysis', 'aliases' => ['data analysis', 'data analytics', 'analytics']],
            'machinelearning' => ['display' => 'Machine Learning', 'aliases' => ['machine learning', 'ml models', 'scikit-learn', 'sklearn']],
            'deeplearning' => ['display' => 'Deep Learning', 'aliases' => ['deep learning', 'neural networks']],
            'nlp' => ['display' => 'NLP', 'aliases' => ['nlp', 'natural language processing', 'llm', 'large language models', 'prompt engineering']],
            'tensorflow' => ['display' => 'TensorFlow', 'aliases' => ['tensorflow']],
            'pytorch' => ['display' => 'PyTorch', 'aliases' => ['pytorch']],
            'pandas' => ['display' => 'Pandas', 'aliases' => ['pandas', 'numpy']],
            'powerbi' => ['display' => 'Power BI', 'aliases' => ['power bi', 'powerbi']],
            'tableau' => ['display' => 'Tableau', 'aliases' => ['tableau', 'looker']],
            'etl' => ['display' => 'ETL', 'aliases' => ['etl', 'data pipelines', 'airflow', 'dbt']],
            'spark' => ['display' => 'Apache Spark', 'aliases' => ['spark', 'pyspark', 'databricks']],
            'kafka' => ['display' => 'Kafka', 'aliases' => ['kafka']],
            'microservices' => ['display' => 'Microservices', 'aliases' => ['microservices', 'service-oriented']],
            'devops' => ['display' => 'DevOps', 'aliases' => ['devops', 'sre', 'site reliability']],
            'security' => ['display' => 'Cybersecurity', 'aliases' => ['cybersecurity', 'information security', 'penetration testing', 'pentest', 'appsec', 'soc 2']],
            'networking' => ['display' => 'Networking', 'aliases' => ['networking', 'tcp/ip', 'dns', 'vpn']],
            'sap' => ['display' => 'SAP', 'aliases' => ['sap']],
            'salesforce' => ['display' => 'Salesforce', 'aliases' => ['salesforce']],
            'hubspot' => ['display' => 'HubSpot', 'aliases' => ['hubspot']],
            'projectmanagement' => ['display' => 'Project Management', 'aliases' => ['project management', 'program management', 'pmp', 'stakeholder management']],
            'productmanagement' => ['display' => 'Product Management', 'aliases' => ['product management', 'product owner', 'product manager']],
            'communication' => ['display' => 'Communication', 'aliases' => ['communication skills', 'written communication', 'verbal communication']],
            'leadership' => ['display' => 'Leadership', 'aliases' => ['leadership', 'people management', 'team lead', 'mentoring']],
            'teamwork' => ['display' => 'Teamwork', 'aliases' => ['teamwork', 'collaboration', 'cross-functional']],
            'problemsolving' => ['display' => 'Problem Solving', 'aliases' => ['problem solving', 'problem-solving', 'critical thinking']],
            'timetracking' => ['display' => 'Time Management', 'aliases' => ['time management', 'prioritization']],
        ];
        return self::$catalog;
    }

    public static function normalize(string $skill): string
    {
        $needle = Text::lower(trim($skill));
        $needle = trim($needle, " .,;|/\\");
        if ($needle === '') {
            return '';
        }
        foreach (self::catalog() as $canonical => $row) {
            if ($needle === $canonical || in_array($needle, array_map([Text::class, 'lower'], $row['aliases']), true)) {
                return $canonical;
            }
        }
        return preg_replace('/[^a-z0-9+#.]+/', '-', $needle) ?? $needle;
    }

    public static function display(string $skill): string
    {
        $canonical = self::normalize($skill);
        return self::catalog()[$canonical]['display'] ?? self::titleCase($skill);
    }

    public static function titleCase(string $value): string
    {
        $value = str_replace(['-', '_'], ' ', $value);
        return mb_convert_case($value, MB_CASE_TITLE, 'UTF-8');
    }

    /** @return string[] canonical skill keys detected in free text */
    public static function extract(string $text, int $limit = 40): array
    {
        $hay = Text::lower($text);
        if ($hay === '') {
            return [];
        }
        $found = [];
        foreach (self::catalog() as $canonical => $row) {
            foreach ($row['aliases'] as $alias) {
                $alias = Text::lower($alias);
                if (mb_strlen($alias) < 2) {
                    continue;
                }
                $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($alias, '/') . '(?![\p{L}\p{N}])/iu';
                if (preg_match($pattern, $hay)) {
                    $found[$canonical] = true;
                    break;
                }
            }
            if (count($found) >= $limit) {
                break;
            }
        }
        return array_keys($found);
    }

    /** @param string[] $skills @return string[] */
    public static function normalizeList(array $skills): array
    {
        $out = [];
        foreach ($skills as $skill) {
            $canonical = self::normalize((string) $skill);
            if ($canonical !== '' && !in_array($canonical, $out, true)) {
                $out[] = $canonical;
            }
        }
        return $out;
    }

    /** @return string[] */
    public static function displays(array $skills): array
    {
        $out = [];
        foreach ($skills as $skill) {
            $out[] = self::display((string) $skill);
        }
        return array_values(array_unique($out));
    }
}
