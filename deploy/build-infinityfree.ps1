# ---------------------------------------------------------------------------
# Construit l'archive de deploiement pour InfinityFree (htdocs).
#
# Usage :
#   powershell -ExecutionPolicy Bypass -File deploy\build-infinityfree.ps1
#
# L'archive generee contient :
#   - tout le projet (public/, src/, vendor/, database/, scripts/, storage/)
#   - le fichier .htaccess racine adapte a InfinityFree
#   - .env.example (jamais de .env reel)
# Il suffit ensuite de decompresser l'archive dans htdocs/.
# ---------------------------------------------------------------------------

param(
    [string]$OutputZip = (Join-Path $env:TEMP 'campus-france-pay-infinityfree.zip')
)

$ErrorActionPreference = 'Stop'

$root  = Split-Path -Parent $PSScriptRoot
$stage = Join-Path $env:TEMP 'campus-france-pay-infinityfree'

if (Test-Path $stage) {
    Remove-Item -Path $stage -Recurse -Force
}
New-Item -ItemType Directory -Force -Path $stage | Out-Null

foreach ($dossier in @('public', 'src', 'vendor', 'database', 'scripts')) {
    Copy-Item -Path (Join-Path $root $dossier) -Destination (Join-Path $stage $dossier) -Recurse
}

New-Item -ItemType Directory -Force -Path (Join-Path $stage 'storage\mails') | Out-Null
New-Item -ItemType Directory -Force -Path (Join-Path $stage 'storage\logs') | Out-Null

foreach ($fichier in @('.env.example', 'composer.json', 'composer.lock', 'README.md')) {
    Copy-Item -Path (Join-Path $root $fichier) -Destination (Join-Path $stage $fichier)
}

# Le .htaccess racine d'InfinityFree (different de public/.htaccess)
Copy-Item -Path (Join-Path $root 'deploy\infinityfree\htaccess') -Destination (Join-Path $stage '.htaccess')

$outDir = Split-Path -Parent $OutputZip
if ($outDir -and -not (Test-Path $outDir)) {
    New-Item -ItemType Directory -Force -Path $outDir | Out-Null
}
if (Test-Path $OutputZip) {
    Remove-Item -Path $OutputZip -Force
}

# Compress-Archive avec '*', puis verification que les fichiers caches
# (comme .htaccess et .env.example) sont bien dans l'archive.
Compress-Archive -Path (Join-Path $stage '*') -DestinationPath $OutputZip

Add-Type -AssemblyName System.IO.Compression.FileSystem
$archive = [System.IO.Compression.ZipFile]::OpenRead($OutputZip)
try {
    $entries = $archive.Entries | ForEach-Object { $_.FullName.Replace('\', '/') }
    foreach ($requis in @('.htaccess', '.env.example', 'public/index.php', 'vendor/autoload.php')) {
        if ($entries -notcontains $requis) {
            throw "Fichier manquant dans l'archive : $requis"
        }
    }
    if ($entries -contains '.env') {
        throw "L'archive ne doit pas contenir le fichier .env"
    }
    $nbFichiers = ($entries | Where-Object { $_ -notmatch '/$' }).Count
} finally {
    $archive.Dispose()
}

Write-Host "Archive prete : $OutputZip"
Write-Host "Fichiers : $nbFichiers"
Write-Host "Dossier de travail : $stage"
