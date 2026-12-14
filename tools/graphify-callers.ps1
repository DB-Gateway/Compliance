param(
    [Parameter(Mandatory)]
    [ValidateNotNullOrEmpty()]
    [string]$Symbol,
    [int]$Depth = 5
)

$repoRoot = Split-Path -Parent $PSScriptRoot
$graphify = Join-Path $repoRoot 'storage/app/private/codex-tools/graphify/bin/graphify.exe'
$graph = Join-Path $repoRoot 'graphify-out/graph.json'

if (!(Test-Path -LiteralPath $graphify -PathType Leaf) -or !(Test-Path -LiteralPath $graph -PathType Leaf)) {
    throw 'The local Graphify CLI and GW-CMS graph are required. See docs/agent/architecture.md.'
}

$previousQueryLogSetting = $env:GRAPHIFY_QUERY_LOG_DISABLE
$previousPythonEncoding = $env:PYTHONUTF8
try {
    $env:GRAPHIFY_QUERY_LOG_DISABLE = '1'
    $env:PYTHONUTF8 = '1'
    $output = @(& $graphify affected $Symbol --graph $graph --depth $Depth --relation calls)
    $status = $LASTEXITCODE
} finally {
    $env:GRAPHIFY_QUERY_LOG_DISABLE = $previousQueryLogSetting
    $env:PYTHONUTF8 = $previousPythonEncoding
}

if ($status -ne 0) {
    $output
    exit $status
}

$byFile = [ordered]@{}
foreach ($line in $output) {
    if ($line -match '^- (.+) \[calls\] (.+):L(\d+(?:,L\d+)*)\s*$') {
        $caller = $Matches[1] -replace '^\.|\(\)$'
        $file = $Matches[2]
        $lines = $Matches[3].Replace('L', '')
        if (!$byFile.Contains($file)) {
            $byFile[$file] = [System.Collections.Generic.List[string]]::new()
        }
        $byFile[$file].Add("${caller}: $lines")
    } elseif ($line -notmatch '^\s*$|^(Affected nodes for |Relations: |Depth: )') {
        # Keep diagnostics and unfamiliar output intact.
        $output
        return
    }
}

if ($byFile.Count -eq 0) {
    $output
    return
}

foreach ($file in $byFile.Keys) {
    $file
    $byFile[$file]
}
