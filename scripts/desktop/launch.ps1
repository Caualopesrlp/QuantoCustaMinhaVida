$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName System.Windows.Forms

$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$HostIp = '127.0.0.1'
$Port = 8000
$AppUrl = "http://${HostIp}:${Port}"
$HealthUrl = "${AppUrl}/up"
$RuntimeDir = Join-Path $ProjectRoot 'storage\app\desktop'
$BrowserProfileDir = Join-Path $RuntimeDir 'browser-profile'
$StdoutLog = Join-Path $RuntimeDir 'server.log'
$StderrLog = Join-Path $RuntimeDir 'server-error.log'

New-Item -ItemType Directory -Path $RuntimeDir -Force | Out-Null
New-Item -ItemType Directory -Path $BrowserProfileDir -Force | Out-Null

function Show-ErrorDialog {
    param([string]$Message)
    [System.Windows.Forms.MessageBox]::Show(
        $Message,
        'QuantoCustaMinhaVida',
        [System.Windows.Forms.MessageBoxButtons]::OK,
        [System.Windows.Forms.MessageBoxIcon]::Error
    ) | Out-Null
}

function Test-AppHealthy {
    try {
        $resp = Invoke-WebRequest -Uri $HealthUrl -UseBasicParsing -TimeoutSec 2
        return ($resp.StatusCode -eq 200)
    } catch {
        return $false
    }
}

function Test-PortInUse {
    param([int]$TargetPort)
    $listener = Get-NetTCPConnection -LocalAddress $HostIp -LocalPort $TargetPort -State Listen -ErrorAction SilentlyContinue
    if ($null -ne $listener) {
        return $true
    }
    $anyListener = Get-NetTCPConnection -LocalPort $TargetPort -State Listen -ErrorAction SilentlyContinue
    return ($null -ne $anyListener)
}

function Find-PhpExecutable {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd -and $cmd.Source -and (Test-Path $cmd.Source)) {
        return $cmd.Source
    }
    $fallbacks = @(
        'C:\xampp\php\php.exe',
        'C:\php\php.exe'
    )
    foreach ($candidate in $fallbacks) {
        if (Test-Path $candidate) {
            return $candidate
        }
    }
    return $null
}

function Find-BrowserExecutable {
    $chromiumNames = @('brave.exe', 'chrome.exe', 'msedge.exe', 'vivaldi.exe', 'opera.exe', 'chromium.exe', 'arc.exe')

    # 1. Respeita o navegador padrao do Windows se for baseado em Chromium (suporta --app e --user-data-dir)
    try {
        $progId = (Get-ItemProperty 'HKCU:\Software\Microsoft\Windows\Shell\Associations\UrlAssociations\https\UserChoice' -ErrorAction SilentlyContinue).ProgId
        if ($progId) {
            $openCmd = (Get-ItemProperty "Registry::HKEY_CLASSES_ROOT\$progId\shell\open\command" -ErrorAction SilentlyContinue).'(default)'
            if ($openCmd) {
                $exePath = $null
                if ($openCmd -match '^"([^"]+\.exe)"') {
                    $exePath = $Matches[1]
                } elseif ($openCmd -match '^([^\s]+\.exe)') {
                    $exePath = $Matches[1]
                }
                if ($exePath -and (Test-Path $exePath)) {
                    $exeName = [System.IO.Path]::GetFileName($exePath).ToLowerInvariant()
                    if ($chromiumNames -contains $exeName) {
                        return $exePath
                    }
                }
            }
        }
    } catch {
        # Continua para lista de fallback
    }

    # 2. Fallback caso o padrao nao seja Chromium
    $candidates = @(
        "$env:ProgramFiles\BraveSoftware\Brave-Browser\Application\brave.exe",
        "${env:ProgramFiles(x86)}\BraveSoftware\Brave-Browser\Application\brave.exe",
        "$env:LocalAppData\BraveSoftware\Brave-Browser\Application\brave.exe",
        "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
        "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe",
        "$env:LocalAppData\Google\Chrome\Application\chrome.exe",
        "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
        "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe"
    )
    foreach ($candidate in $candidates) {
        if ($candidate -and (Test-Path $candidate)) {
            return $candidate
        }
    }
    return $null
}

function Stop-ProcessTree {
    param([int]$ProcessId)
    if ($ProcessId -le 0) {
        return
    }
    & taskkill.exe /F /T /PID $ProcessId 2>$null | Out-Null
}

function Get-AppBrowserProcesses {
    param([string]$ProfilePath)
    $escaped = [Regex]::Escape($ProfilePath)
    return Get-CimInstance Win32_Process -ErrorAction SilentlyContinue | Where-Object {
        $_.CommandLine -and $_.CommandLine -match $escaped
    }
}

$phpProcess = $null
$startedServer = $false

try {
    $browserExe = Find-BrowserExecutable
    if (-not $browserExe) {
        Show-ErrorDialog 'Nao foi encontrado um navegador compativel (Brave, Chrome ou Edge) neste computador.'
        exit 1
    }

    if (-not (Test-AppHealthy)) {
        if (Test-PortInUse -TargetPort $Port) {
            Show-ErrorDialog "A porta $Port ja esta em uso por outro programa. Feche esse programa e tente novamente."
            exit 1
        }

        $phpExe = Find-PhpExecutable
        if (-not $phpExe) {
            Show-ErrorDialog 'Nao foi encontrado o executavel do PHP (php.exe).'
            exit 1
        }

        $manifestPath = Join-Path $ProjectRoot 'public\build\manifest.json'
        if (-not (Test-Path $manifestPath)) {
            $buildProc = Start-Process -FilePath 'cmd.exe' `
                -ArgumentList '/c', 'npm run build' `
                -WorkingDirectory $ProjectRoot `
                -WindowStyle Hidden `
                -Wait `
                -PassThru
            if ($buildProc.ExitCode -ne 0) {
                Show-ErrorDialog 'Falha ao compilar os assets (npm run build).'
                exit 1
            }
        }

        $artisanArgs = @(
            'artisan',
            'serve',
            "--host=$HostIp",
            "--port=$Port",
            '--no-reload'
        )

        $phpProcess = Start-Process -FilePath $phpExe `
            -ArgumentList $artisanArgs `
            -WorkingDirectory $ProjectRoot `
            -WindowStyle Hidden `
            -RedirectStandardOutput $StdoutLog `
            -RedirectStandardError $StderrLog `
            -PassThru
        $startedServer = $true

        $deadline = (Get-Date).AddSeconds(15)
        $isReady = $false
        while ((Get-Date) -lt $deadline) {
            if ($phpProcess.HasExited) {
                break
            }
            if (Test-AppHealthy) {
                $isReady = $true
                break
            }
            Start-Sleep -Milliseconds 250
        }

        if (-not $isReady) {
            Show-ErrorDialog "Nao foi possivel iniciar o servidor local em $AppUrl. Verifique storage\app\desktop\server-error.log."
            exit 1
        }
    }

    $browserArgs = @(
        "--app=$AppUrl",
        "--user-data-dir=$BrowserProfileDir",
        '--no-first-run',
        '--no-default-browser-check'
    )

    $startedAt = Get-Date
    $browserProc = Start-Process -FilePath $browserExe `
        -ArgumentList $browserArgs `
        -WorkingDirectory $ProjectRoot `
        -PassThru

    if ($startedServer) {
        $browserProc.WaitForExit()

        # Se o launcher do navegador delegou para outro processo do mesmo perfil isolado, aguarda encerrar
        if (((Get-Date) - $startedAt).TotalSeconds -lt 5) {
            while ($true) {
                $running = Get-AppBrowserProcesses -ProfilePath $BrowserProfileDir
                if (-not $running) {
                    break
                }
                Start-Sleep -Milliseconds 500
            }
        }
    }
} catch {
    Show-ErrorDialog ("Erro ao iniciar o QuantoCustaMinhaVida: " + $_.Exception.Message)
    exit 1
} finally {
    if ($startedServer -and $phpProcess -and -not $phpProcess.HasExited) {
        Stop-ProcessTree -ProcessId $phpProcess.Id
    }
}
