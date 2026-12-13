param(
    [switch]$PhpUnitOnly
)

$ErrorActionPreference = 'Stop'

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw 'Không tìm thấy docker CLI. Hãy cài/mở Docker Desktop rồi thử lại.'
}

if (-not (Test-Path -LiteralPath (Join-Path (Get-Location) 'docker-compose.yml'))) {
    throw 'Hãy chạy script từ thư mục gốc dự án, nơi có docker-compose.yml.'
}

$results = [System.Collections.Generic.List[object]]::new()
$script:LastTestOutput = ''

function Invoke-TestStep {
    param(
        [Parameter(Mandatory = $true)][string]$Name,
        [Parameter(Mandatory = $true)][string[]]$Arguments
    )

    Write-Host "`n=== $Name ===" -ForegroundColor Cyan
    $stdoutpath = [System.IO.Path]::GetTempFileName()
    $stderrpath = [System.IO.Path]::GetTempFileName()
    try {
        $dockerpath = (Get-Command docker -ErrorAction Stop).Source
        $dockerarguments = @('compose') + $Arguments
        $argumentline = ($dockerarguments | ForEach-Object { '"' + $_.Replace('"', '\"') + '"' }) -join ' '
        $process = Start-Process -FilePath $dockerpath -ArgumentList $argumentline -Wait -PassThru -NoNewWindow `
            -RedirectStandardOutput $stdoutpath -RedirectStandardError $stderrpath
        $stdout = [System.IO.File]::ReadAllText($stdoutpath)
        $stderr = [System.IO.File]::ReadAllText($stderrpath)
        $script:LastTestOutput = $stdout + "`n" + $stderr
        if ($stdout) { Write-Host $stdout.TrimEnd() }
        if ($stderr) { Write-Host $stderr.TrimEnd() }
        $code = $process.ExitCode
    } finally {
        Remove-Item -LiteralPath $stdoutpath, $stderrpath -Force -ErrorAction SilentlyContinue
    }
    $results.Add([pscustomobject]@{ Name = $Name; ExitCode = $code })
    if ($code -eq 0) {
        Write-Host "${Name}: PASS" -ForegroundColor Green
    } else {
        Write-Host "${Name}: FAIL (exit $code)" -ForegroundColor Red
    }
}

$phpunittestfiles = @(
    'kanban_external_test.php',
    'linked_assignment_test.php',
    'local/contribution/evidence_summary_test.php',
    'privacy/provider_test.php',
    'task/deadline_notifications_test.php'
)
foreach ($testfile in $phpunittestfiles) {
    Invoke-TestStep -Name "Moodle PHPUnit: $testfile" -Arguments @(
        'exec', '-T', 'moodle', 'php', 'vendor/bin/phpunit', '--testdox', "mod/kanban/tests/$testfile"
    )
}

if (-not $PhpUnitOnly) {
    Invoke-TestStep -Name 'Khởi động Selenium cho Behat' -Arguments @(
        '--profile', 'test', 'up', '-d', 'selenium'
    )

    if ($results[-1].ExitCode -eq 0) {
        Invoke-TestStep -Name 'Moodle Behat: toàn bộ kịch bản Kanban' -Arguments @(
            'exec', '-T', 'moodle', 'php', 'admin/tool/behat/cli/run.php',
            '--profile=chrome', '--feature=/var/www/html/mod/kanban/tests/behat/mod_kanban.feature'
        )
        if ($results[-1].ExitCode -ne 0 -and $script:LastTestOutput -match '(?i)behat test site is outdated') {
            $results.RemoveAt($results.Count - 1)
            Write-Host "`nSite Behat đã cũ. Script sẽ tạo lại site test riêng (prefix behat_, dataroot /var/moodledata_behat), không đụng site Moodle chính hay PHPUnit." -ForegroundColor Yellow
            Invoke-TestStep -Name 'Khởi tạo lại site Behat test riêng' -Arguments @(
                'exec', '-T', 'moodle', 'php', 'admin/tool/behat/cli/init.php'
            )
            if ($results[-1].ExitCode -eq 0) {
                Invoke-TestStep -Name 'Chạy lại Moodle Behat sau khi khởi tạo' -Arguments @(
                    'exec', '-T', 'moodle', 'php', 'admin/tool/behat/cli/run.php',
                    '--profile=chrome', '--feature=/var/www/html/mod/kanban/tests/behat/mod_kanban.feature'
                )
            } else {
                $results.Add([pscustomobject]@{ Name = 'Moodle Behat sau khi khởi tạo'; ExitCode = 1 })
                Write-Host 'Không chạy lại Behat vì khởi tạo site test thất bại.' -ForegroundColor Red
            }
        }
    } else {
        $results.Add([pscustomobject]@{ Name = 'Moodle Behat: toàn bộ kịch bản Kanban'; ExitCode = 1 })
        Write-Host 'Bỏ qua Behat vì không khởi động được Selenium.' -ForegroundColor Yellow
    }
}

Write-Host "`n=== Tổng kết ===" -ForegroundColor Cyan
$results | Format-Table -AutoSize

if (@($results | Where-Object { $_.ExitCode -ne 0 }).Count -gt 0) {
    exit 1
}

exit 0
