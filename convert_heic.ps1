# ============================================================
#  Convert all HEIC files in ./media to JPG
#  Run this on Windows before uploading to your host:
#    Right-click > "Run with PowerShell"
#  Requires: Windows 10/11 (has built-in HEIC codec support)
# ============================================================

$mediaPath = Join-Path $PSScriptRoot "media"
$heicFiles = Get-ChildItem -Path $mediaPath -Filter "*.HEIC" -ErrorAction SilentlyContinue
$heicFiles += Get-ChildItem -Path $mediaPath -Filter "*.heic" -ErrorAction SilentlyContinue

if ($heicFiles.Count -eq 0) {
    Write-Host "No HEIC files found in ./media" -ForegroundColor Yellow
    exit
}

Add-Type -AssemblyName System.Drawing

foreach ($file in $heicFiles) {
    $destPath = [System.IO.Path]::ChangeExtension($file.FullName, ".jpg")
    try {
        $img = [System.Drawing.Image]::FromFile($file.FullName)
        $encoder = [System.Drawing.Imaging.ImageCodecInfo]::GetImageEncoders() |
                   Where-Object { $_.MimeType -eq "image/jpeg" } |
                   Select-Object -First 1
        $params = New-Object System.Drawing.Imaging.EncoderParameters(1)
        $params.Param[0] = New-Object System.Drawing.Imaging.EncoderParameter(
            [System.Drawing.Imaging.Encoder]::Quality, 90L
        )
        $img.Save($destPath, $encoder, $params)
        $img.Dispose()
        Write-Host "Converted: $($file.Name) -> $([System.IO.Path]::GetFileName($destPath))" -ForegroundColor Green
    } catch {
        Write-Host "Failed: $($file.Name) — $_" -ForegroundColor Red
        Write-Host "  Tip: Make sure the HEIC codec is installed (Microsoft HEIF Image Extensions from the Store)" -ForegroundColor Yellow
    }
}

Write-Host "`nDone. Upload the JPG files to your server's /media folder." -ForegroundColor Cyan
