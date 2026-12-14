$ErrorActionPreference = 'Continue'
$base = Join-Path $PSScriptRoot 'public\cafe\photos'
New-Item -ItemType Directory -Force -Path $base | Out-Null
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$photos = @{
    'hero' = 'https://images.pexels.com/photos/11689773/pexels-photo-11689773.jpeg?auto=compress&cs=tinysrgb&w=1600'
    'latte' = 'https://images.pexels.com/photos/35159881/pexels-photo-35159881.jpeg?auto=compress&cs=tinysrgb&w=800'
    'americano' = 'https://images.pexels.com/photos/7781785/pexels-photo-7781785.jpeg?auto=compress&cs=tinysrgb&w=800'
    'matcha' = 'https://images.pexels.com/photos/8004561/pexels-photo-8004561.jpeg?auto=compress&cs=tinysrgb&w=800'
    'croissant' = 'https://images.pexels.com/photos/16543194/pexels-photo-16543194.jpeg?auto=compress&cs=tinysrgb&w=800'
    'aren' = 'https://images.pexels.com/photos/11136849/pexels-photo-11136849.jpeg?auto=compress&cs=tinysrgb&w=800'
}
foreach ($key in $photos.Keys) {
    $dest = Join-Path $base ($key + '.jpg')
    if (!(Test-Path -LiteralPath $dest) -or (Get-Item -LiteralPath $dest).Length -lt 1024) {
        try {
            Invoke-WebRequest -Uri $photos[$key] -UseBasicParsing -TimeoutSec 8 -OutFile ($dest + '.tmp') -ErrorAction Stop
            Move-Item -LiteralPath ($dest + '.tmp') -Destination $dest -Force -ErrorAction Stop
        } catch { Remove-Item -LiteralPath ($dest + '.tmp') -ErrorAction SilentlyContinue; Write-Host "Foto $key belum tersedia; browser akan mencoba sumber online." }
    }
}
