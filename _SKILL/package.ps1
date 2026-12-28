$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression,System.IO.Compression.FileSystem
$root = Split-Path -Parent $PSScriptRoot
$header = Get-Content -LiteralPath (Join-Path $root 'calender.php') -Raw
if ($header -notmatch '(?m)^ \* Version: (\d+\.\d+\.\d+)\s*$') {
    throw 'Versão inválida em calender.php'
}
$tag = 'v' + $Matches[1]
$buffer = [IO.MemoryStream]::new()
$archive = [IO.Compression.ZipArchive]::new($buffer, [IO.Compression.ZipArchiveMode]::Create, $true)
try {
    foreach ($file in 'calender.php','calender-admin.php','calender-update.php','calender-filters.js','calender.css') {
        [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, (Join-Path $root $file), "calender/$file")
    }
} finally {
    $archive.Dispose()
}
[IO.File]::WriteAllBytes((Join-Path $root 'calender.zip'), $buffer.ToArray())
$buffer.Dispose()
Write-Output "Publique calender.zip no GitHub com a tag exata $tag"

