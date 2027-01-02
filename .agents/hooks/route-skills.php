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
$normalized = ltrim((string) preg_replace('/^[\s\d\.\)\-\*#]+/', '', $lower));

// Skip read-only / informational questions with no edit, fix, or audit action.
$hasActionIntent = (bool) preg_match(
    '/\b(add|build|create|implement|update|change|replace|remove|delete|fix|debug|refactor|simplify|audit|optimize|redesign|polish|restyle|setup|set up|write|test|migrate|commit|split|wire|harden)\b/i',
    $lower
);
$hasConcreteEditIntent = (bool) preg_match(
    '/\b(add|build|create|implement|update|change|replace|remove|delete|fix|debug|refactor|redesign|polish|restyle|migrate|wire|harden)\b/i',
    $lower
);
$startsAsQuestion = (bool) preg_match(
    '/^(what|why|how|where|when|who|which|did you|do you|does|is|are|can you explain|explain|tell me|diff of|difference|compare|should we|would you)\b/i',
    $normalized
);

if (($startsAsQuestion && ! $hasConcreteEditIntent) || (str_contains($prompt, '?') && ! $hasConcreteEditIntent) || (! $hasActionIntent && ! preg_match('/\b(bug|broken|error|exception|stack trace|500|422|403|404|failing|failed|fails|crash|not working|doesn\'t work|regression)\b/i', $lower))) {
    echo '{}';
    exit(0);
}

$matched = [];
$add = static function (string $skill) use (&$matched): void {
    if (! in_array($skill, $matched, true)) {
        $matched[] = $skill;
    }
};

// 1. Visual design / redesign / polish (explicit verbs only; AGENTS.md + DESIGN.md cover routine UI edits).
if (preg_match('/\b(redesign|polish|restyle|visual hierarchy|typography|bolder|quieter|critique|design system)\b/i', $lower)) {
    $add('impeccable');
}

// 2. Debugging / failing tests / runtime errors.
if (preg_match('/\b(bug|broken|error|exception|stack trace|500|422|403|404|failing|failed|fails|crash|not working|doesn\'t work|regression|debug)\b/i', $lower)) {
    $add('debugging-and-error-recovery');
}

// 3. Accessibility.
if (preg_match('/\b(wcag|a11y|accessibility|screen reader|contrast|aria|axe|pa11y)\b/i', $lower)) {
    $add('accessibility-engineering');
}

// 4. Security / auth / RBAC / PII (tightened to avoid false positives on bare "pdf", "upload", or "security").
if (preg_match('/\b(auth|login|password|session|csrf|xss|sql injection|role|permission|access control|authorized id|secretary|pii|owasp|harden|vulnerability|security audit|security review|security fix|security check)\b/i', $lower)) {
    $add('security-and-hardening');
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
