$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName System.Drawing

$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$SourcePng = Join-Path $ProjectRoot 'public\images\logo2.png'
$IconPath = Join-Path $ProjectRoot 'public\images\app.ico'
$VbsPath = Join-Path $ProjectRoot 'QuantoCustaMinhaVida.vbs'
$DesktopDir = [Environment]::GetFolderPath('Desktop')
$ShortcutPath = Join-Path $DesktopDir 'QuantoCustaMinhaVida.lnk'

if (-not (Test-Path $SourcePng)) {
    throw "Logo not found: $SourcePng"
}
if (-not (Test-Path $VbsPath)) {
    throw "Launcher VBS not found: $VbsPath"
}

function New-RoundedRectPath {
    param(
        [float]$X,
        [float]$Y,
        [float]$Width,
        [float]$Height,
        [float]$Radius
    )
    $path = New-Object System.Drawing.Drawing2D.GraphicsPath
    $diameter = $Radius * 2.0
    $path.AddArc($X, $Y, $diameter, $diameter, 180, 90)
    $path.AddArc($X + $Width - $diameter, $Y, $diameter, $diameter, 270, 90)
    $path.AddArc($X + $Width - $diameter, $Y + $Height - $diameter, $diameter, $diameter, 0, 90)
    $path.AddArc($X, $Y + $Height - $diameter, $diameter, $diameter, 90, 90)
    $path.CloseFigure()
    return $path
}

function Convert-PngToMultiSizeIco {
    param(
        [string]$InputPng,
        [string]$OutputIco,
        [int[]]$Sizes = @(16, 32, 48, 64, 128, 256)
    )

    $srcImage = [System.Drawing.Image]::FromFile($InputPng)
    try {
        $pngBuffers = @()
        foreach ($size in $Sizes) {
            $bmp = New-Object System.Drawing.Bitmap($size, $size, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
            $g = [System.Drawing.Graphics]::FromImage($bmp)
            try {
                $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::HighQuality
                $g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
                $g.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
                $g.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality
                $g.Clear([System.Drawing.Color]::Transparent)

                # Rounded dark slate background badge so logo2.png has crisp contrast everywhere
                $radius = [float]($size * 0.20)
                $rectPath = New-RoundedRectPath -X 0 -Y 0 -Width ($size - 0.5) -Height ($size - 0.5) -Radius $radius
                $bgBrush = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(255, 15, 23, 42))
                try {
                    $g.FillPath($bgBrush, $rectPath)
                } finally {
                    $bgBrush.Dispose()
                    $rectPath.Dispose()
                }

                # Preserve aspect ratio with padding
                $padding = [float]($size * 0.12)
                $maxW = [float]$size - ($padding * 2.0)
                $maxH = [float]$size - ($padding * 2.0)
                $scale = [Math]::Min($maxW / $srcImage.Width, $maxH / $srcImage.Height)
                $drawW = [float]($srcImage.Width * $scale)
                $drawH = [float]($srcImage.Height * $scale)
                $drawX = ([float]$size - $drawW) / 2.0
                $drawY = ([float]$size - $drawH) / 2.0

                $destRect = New-Object System.Drawing.RectangleF($drawX, $drawY, $drawW, $drawH)
                $g.DrawImage($srcImage, $destRect)
            } finally {
                $g.Dispose()
            }

            $ms = New-Object System.IO.MemoryStream
            try {
                $bmp.Save($ms, [System.Drawing.Imaging.ImageFormat]::Png)
                $pngBuffers += ,@($size, $ms.ToArray())
            } finally {
                $ms.Dispose()
                $bmp.Dispose()
            }
        }

        $fs = [System.IO.File]::Create($OutputIco)
        $bw = New-Object System.IO.BinaryWriter($fs)
        try {
            # ICONDIR header
            $bw.Write([uint16]0)
            $bw.Write([uint16]1)
            $bw.Write([uint16]$pngBuffers.Count)

            $offset = 6 + (16 * $pngBuffers.Count)
            foreach ($entry in $pngBuffers) {
                $sz = [int]$entry[0]
                $bytes = [byte[]]$entry[1]
                $dimByte = if ($sz -ge 256) { [byte]0 } else { [byte]$sz }

                $bw.Write($dimByte)            # Width
                $bw.Write($dimByte)            # Height
                $bw.Write([byte]0)             # Color count
                $bw.Write([byte]0)             # Reserved
                $bw.Write([uint16]1)           # Color planes
                $bw.Write([uint16]32)          # Bits per pixel
                $bw.Write([uint32]$bytes.Length)
                $bw.Write([uint32]$offset)

                $offset += $bytes.Length
            }

            foreach ($entry in $pngBuffers) {
                $bw.Write([byte[]]$entry[1])
            }
        } finally {
            $bw.Dispose()
            $fs.Dispose()
        }
    } finally {
        $srcImage.Dispose()
    }
}

Convert-PngToMultiSizeIco -InputPng $SourcePng -OutputIco $IconPath
Write-Output "ICON_CREATED: $IconPath"

$wsh = New-Object -ComObject WScript.Shell
$shortcut = $wsh.CreateShortcut($ShortcutPath)
$shortcut.TargetPath = "$env:SystemRoot\System32\wscript.exe"
$shortcut.Arguments = "`"$VbsPath`""
$shortcut.WorkingDirectory = $ProjectRoot
$shortcut.IconLocation = "$IconPath,0"
$shortcut.WindowStyle = 7
$shortcut.Description = 'Abrir QuantoCustaMinhaVida'
$shortcut.Save()

Write-Output "SHORTCUT_CREATED: $ShortcutPath"
