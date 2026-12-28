$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression,System.IO.Compression.FileSystem
$root = Split-Path -Parent $PSScriptRoot
$buffer = [IO.MemoryStream]::new()
$archive = [IO.Compression.ZipArchive]::new($buffer, [IO.Compression.ZipArchiveMode]::Create, $true)
try {
    foreach ($file in 'calender.php','calender-admin.php','calender-update.php','calender-filters.js') {
        [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, (Join-Path $root $file), "calender/$file")
    }
} finally {
    $archive.Dispose()
}
[IO.File]::WriteAllBytes((Join-Path $root 'calender.zip'), $buffer.ToArray())
$buffer.Dispose()

