<#
.SYNOPSIS
    Run common GW-CMS commands quietly on pass and verbosely on failure (Windows PowerShell 5.1 compatible).

.EXAMPLE
    powershell -NoProfile -File .\tools\quiet-run.ps1 test tests/Unit/Dnd/ComplianceReportAggregatorTest.php
    powershell -NoProfile -File .\tools\quiet-run.ps1 test --filter=ComplianceReportAggregatorTest
    powershell -NoProfile -File .\tools\quiet-run.ps1 pint
    powershell -NoProfile -File .\tools\quiet-run.ps1 pint --bail
    powershell -NoProfile -File .\tools\quiet-run.ps1 pint app/Models/User.php
    powershell -NoProfile -File .\tools\quiet-run.ps1 js tests/js/dnd-reports.test.mjs
    powershell -NoProfile -File .\tools\quiet-run.ps1 build
    powershell -NoProfile -File .\tools\quiet-run.ps1 run git diff --check
#>

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Continue'

function Show-Usage {
    Write-Output 'Usage: tools/quiet-run.ps1 <test|pint|js|build|run> [args...]'
}

# Read raw $args directly (no [CmdletBinding]/param) so PowerShell never hijacks
# forwarded flags like -r, --stat, --filter, or --.
$rawArgs = @($args)
if ($rawArgs.Count -eq 0 -or [string]::IsNullOrWhiteSpace([string]$rawArgs[0])) {
    Show-Usage
    exit 2
}

$Mode = [string]$rawArgs[0]
[string[]]$Rest = @()
if ($rawArgs.Count -gt 1) {
    [string[]]$Rest = @($rawArgs[1..($rawArgs.Count - 1)] | ForEach-Object { [string]$_ })
}

$repoRoot = Split-Path -Parent $PSScriptRoot
$exe = $null
[string[]]$cmdArgs = @()
$modeKey = $Mode.ToLowerInvariant()
$label = $modeKey
$useRepoRoot = $true
$showLinesOnPass = $false
$isMetaFlag = @($Rest | Where-Object { $_ -in @('--help', '-h', '--version', '-V') }).Count -gt 0

switch ($modeKey) {
    'test' {
        $exe = 'php'
        if ($isMetaFlag) {
            $cmdArgs = @('artisan', 'test', '--no-ansi') + $Rest
            $showLinesOnPass = $true
        } else {
            $cmdArgs = @('artisan', 'test', '--compact', '--no-ansi') + $Rest
        }
        $label = if ($Rest.Count -gt 0) { "test $($Rest -join ' ')" } else { 'test' }
    }
    'pint' {
        $exe = 'php'
        if ($isMetaFlag) {
            $cmdArgs = @('vendor/bin/pint') + $Rest
            $showLinesOnPass = $true
            $label = "pint $($Rest -join ' ')"
        } else {
            $hasPath = @($Rest | Where-Object { $_ -notlike '-*' }).Count -gt 0
            if ($hasPath) {
                $cmdArgs = @('vendor/bin/pint', '--test') + $Rest
                $label = "pint $($Rest -join ' ')"
            } else {
                $cmdArgs = @('vendor/bin/pint', '--test', '--dirty') + $Rest
                $label = if ($Rest.Count -gt 0) { "pint --dirty $($Rest -join ' ')" } else { 'pint --dirty' }
            }
        }
    }
    'js' {
        $exe = 'node'
        if ($isMetaFlag) {
            $cmdArgs = $Rest
            $showLinesOnPass = $true
        } else {
            # Reporter "spec" stays hidden on pass and gives readable traces + exact counts on fail.
            $cmdArgs = @('--test', '--test-reporter=spec') + $Rest
        }
        $label = if ($Rest.Count -gt 0) { "js $($Rest -join ' ')" } else { 'js' }
    }
    'build' {
        $exe = 'npx.cmd'
        $cmdArgs = @('vite', 'build', '--logLevel', 'warn') + $Rest
        $label = 'build'
        $showLinesOnPass = $true
    }
    'run' {
        if ($Rest.Count -eq 0) {
            Write-Output 'Error: "run" requires a command to execute.'
            Show-Usage
            exit 2
        }
        $exe = $Rest[0]
        if ($Rest.Count -gt 1) {
            $cmdArgs = @($Rest[1..($Rest.Count - 1)])
        }
        $label = ($Rest -join ' ')
        $useRepoRoot = $false
    }
    default {
        Write-Output "Error: Unknown mode '$Mode'."
        Show-Usage
        exit 2
    }
}

$resolved = Get-Command -Name $exe -ErrorAction SilentlyContinue
if (-not $resolved) {
    Write-Output "FAIL (127): $label -- command not found: $exe"
    exit 127
}

$pushed = $false
try {
    if ($useRepoRoot) {
        Push-Location -LiteralPath $repoRoot
        $pushed = $true
    }
    $global:LASTEXITCODE = 0
    $rawOutput = @(& $exe @cmdArgs 2>&1 | ForEach-Object { "$_" })
    $exitCode = if ($null -eq $LASTEXITCODE) { 0 } else { [int]$LASTEXITCODE }
} finally {
    if ($pushed) {
        Pop-Location
    }
}

if ($exitCode -eq 0) {
    if ($isMetaFlag) {
        $rawOutput | ForEach-Object { Write-Output $_ }
        exit 0
    }

    $detail = ''
    if ($modeKey -eq 'test') {
        $joined = $rawOutput -join "`n"
        $noTests = ($joined -match 'No tests (found|executed)') -or ($joined -match '\b0 tests\b')
        $summaryLine = $rawOutput | Where-Object { $_ -match '^\s*(Tests:|OK \()' } | Select-Object -Last 1
        if ($noTests -or -not $summaryLine) {
            Write-Output "FAIL (no tests ran): $label"
            if ($rawOutput.Count -gt 0) {
                $rawOutput | ForEach-Object { Write-Output $_ }
            }
            exit 1
        }
        $detail = " | $(($summaryLine.Trim()) -replace '\s+', ' ')"
    } elseif ($modeKey -eq 'js') {
        $passLine = $rawOutput | Where-Object { $_ -match '\bpass\s+(\d+)\b' } | Select-Object -Last 1
        $testsLine = $rawOutput | Where-Object { $_ -match '\btests\s+(\d+)\b' } | Select-Object -Last 1
        $testCount = if ($testsLine -and ($testsLine -match '\btests\s+(\d+)\b')) { [int]$Matches[1] } else { -1 }
        if ($testCount -le 0) {
            Write-Output "FAIL (no tests ran): $label"
            if ($rawOutput.Count -gt 0) {
                $rawOutput | ForEach-Object { Write-Output $_ }
            }
            exit 1
        }
        $passCount = if ($passLine -and ($passLine -match '\bpass\s+(\d+)\b')) { [int]$Matches[1] } else { $testCount }
        $detail = " | tests $testCount, pass $passCount"
    }

    Write-Output "PASS: $label$detail"
    if ($showLinesOnPass -and $rawOutput.Count -gt 0) {
        $rawOutput | ForEach-Object { Write-Output $_ }
    }
    exit 0
}

Write-Output "FAIL ($exitCode): $label"
if ($rawOutput.Count -gt 0) {
    $rawOutput | ForEach-Object { Write-Output $_ }
}
exit $exitCode
