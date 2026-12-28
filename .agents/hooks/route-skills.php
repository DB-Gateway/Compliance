<?php

declare(strict_types=1);

/**
 * Lightweight PreInvocation skill auto-router for GW-CMS.
 * - Fires only on invocationNum === 0 (once per user turn).
 * - Deduplicates per conversation via artifactDirectoryPath/scratch/.skill_router_state.json.
 * - Caps at 2 non-overlapping skills per prompt and emits {} (0 tokens) when none apply.
 */

$raw = stream_get_contents(STDIN);
if (! is_string($raw) || trim($raw) === '') {
    echo '{}';
    exit(0);
}

$payload = json_decode($raw, true);
if (! is_array($payload)) {
    echo '{}';
    exit(0);
}

$invocationNum = (int) ($payload['invocationNum'] ?? -1);
if ($invocationNum !== 0) {
    echo '{}';
    exit(0);
}

$prompt = trim((string) ($payload['lastUserInput'] ?? ''));
if ($prompt === '' || strlen($prompt) < 8 || str_starts_with($prompt, '/')) {
    echo '{}';
    exit(0);
}

$lower = strtolower($prompt);

// Skip pure read-only / informational questions with no implementation, fix, review, or audit action.
$hasActionIntent = (bool) preg_match(
    '/\b(add|build|create|implement|update|change|replace|remove|delete|fix|debug|refactor|simplify|review|audit|optimize|redesign|polish|restyle|setup|set up|write|test|migrate|commit|split|wire)\b/i',
    $lower
);
$startsAsQuestion = (bool) preg_match(
    '/^(what|why|how|where|when|who|which|did you|do you|does|is |are |can you explain|explain|tell me|diff of|difference|compare)\b/i',
    $lower
);

if ($startsAsQuestion && ! $hasActionIntent) {
    echo '{}';
    exit(0);
}

$matched = [];
$add = static function (string $skill) use (&$matched): void {
    if (! in_array($skill, $matched, true)) {
        $matched[] = $skill;
    }
};

// 1. Visual polish / redesign vs general frontend UI engineering (mutually exclusive to save tokens).
if (preg_match('/\b(redesign|polish|restyle|visual hierarchy|typography|bolder|quieter|critique|design system)\b/i', $lower)) {
    $add('impeccable');
} elseif (preg_match('/\b(ui|ux|ui-ux|modal|dialog|blade|css|tailwind|alpine|frontend|layout|sidebar|badge|button|form|card|table|thumbnail|dropzone|screen|page|widget)\b/i', $lower)) {
    $add('frontend-ui-engineering');
}

// 2. Debugging / failing tests / runtime errors.
if (preg_match('/\b(bug|broken|error|exception|stack trace|500|422|403|404|failing|failed|fails|crash|not working|doesn\'t work|regression|debug)\b/i', $lower)) {
    $add('debugging-and-error-recovery');
}

// 3. Accessibility.
if (preg_match('/\b(wcag|a11y|accessibility|screen reader|contrast|aria|axe|pa11y)\b/i', $lower)) {
    $add('accessibility-engineering');
}

// 4. Security / auth / uploads / roles / PII.
if (preg_match('/\b(auth|login|password|session|csrf|xss|sql injection|role|permission|access control|upload|uploads|pdf|attachment|authorized id|secretary|pii|owasp|harden|vulnerability|security)\b/i', $lower)) {
    $add('security-and-hardening');
}

// 5. Code review / diff review.
if (preg_match('/\b(code review|review my|review the diff|review diff|pr review|pull request|before commit|before merging)\b/i', $lower)) {
    $add('code-review-and-quality');
}

// 6. Performance optimization.
if (preg_match('/\b(slow|performance|n\+1|optimize|latency|query count|core web vitals|bottleneck)\b/i', $lower)) {
    $add('performance-optimization');
}

// 7. Git workflow / commits / releases.
if (preg_match('/\b(commit message|split commits|atomic commits|changelog|merge conflict|rebase|release tag|version bump)\b/i', $lower)) {
    $add('git-workflow-and-versioning');
}

// 8. Code simplification.
if (preg_match('/\b(simplify|clean up|reduce nesting|refactor for clarity)\b/i', $lower)) {
    $add('code-simplification');
}

// 9. Spec / PRD drafting.
if (preg_match('/\b(write a spec|create spec|draft a spec|prd|requirements doc)\b/i', $lower)) {
    $add('spec-driven-development');
}

// 10. TDD for implementation / logic / feature / fix tasks (when a slot remains).
$nonTddOnly = array_intersect($matched, ['code-review-and-quality', 'git-workflow-and-versioning', 'spec-driven-development']);
if (count($matched) < 2 && $nonTddOnly === [] && preg_match('/\b(implement|build|create|add|replace|fix|migrate|endpoint|controller|service|model|feature|crud)\b/i', $lower)) {
    $add('test-driven-development');
}

// Cap at 2 skills max per turn to keep token cost low.
$matched = array_slice($matched, 0, 2);

if ($matched === []) {
    echo '{}';
    exit(0);
}

// Resolve existing SKILL.md paths (workspace first, then global ~/.gemini/config/skills).
$workspaceRoot = dirname(__DIR__, 2);
$homeDir = getenv('USERPROFILE') ?: (getenv('HOME') ?: '');
$resolved = [];

foreach ($matched as $skill) {
    $candidates = [
        $workspaceRoot.DIRECTORY_SEPARATOR.'.agents'.DIRECTORY_SEPARATOR.'skills'.DIRECTORY_SEPARATOR.$skill.DIRECTORY_SEPARATOR.'SKILL.md',
    ];
    if ($homeDir !== '') {
        $candidates[] = $homeDir.DIRECTORY_SEPARATOR.'.gemini'.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'skills'.DIRECTORY_SEPARATOR.$skill.DIRECTORY_SEPARATOR.'SKILL.md';
    }

    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            $resolved[$skill] = str_replace('\\', '/', $candidate);
            break;
        }
    }
}

if ($resolved === []) {
    echo '{}';
    exit(0);
}

// Deduplicate per conversation so already-loaded skills are never re-injected on later turns.
$conversationId = (string) ($payload['conversationId'] ?? '');
$artifactDir = (string) ($payload['artifactDirectoryPath'] ?? '');
$stateFile = null;
$state = [];

if ($conversationId !== '' && $artifactDir !== '') {
    $scratchDir = rtrim($artifactDir, '/\\').DIRECTORY_SEPARATOR.'scratch';
    $stateFile = $scratchDir.DIRECTORY_SEPARATOR.'.skill_router_state.json';
    if (is_file($stateFile)) {
        $decoded = json_decode((string) file_get_contents($stateFile), true);
        if (is_array($decoded)) {
            $state = $decoded;
        }
    }
    $alreadyInjected = is_array($state[$conversationId] ?? null) ? $state[$conversationId] : [];
    foreach ($alreadyInjected as $seen) {
        unset($resolved[$seen]);
    }
}

if ($resolved === []) {
    echo '{}';
    exit(0);
}

if ($stateFile !== null) {
    $scratchDir = dirname($stateFile);
    if (! is_dir($scratchDir)) {
        @mkdir($scratchDir, 0777, true);
    }
    $existing = is_array($state[$conversationId] ?? null) ? $state[$conversationId] : [];
    $state[$conversationId] = array_values(array_unique([...$existing, ...array_keys($resolved)]));
    @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

$list = implode(' and ', array_map(
    static fn (string $path): string => '`'.$path.'`',
    array_values($resolved)
));

$result = [
    'injectSteps' => [
        [
            'systemMessage' => [
                'systemMessage' => "Auto-selected skills for this prompt: read {$list} before editing files.",
            ],
        ],
    ],
];

echo json_encode($result, JSON_UNESCAPED_SLASHES);
