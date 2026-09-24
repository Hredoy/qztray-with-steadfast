<?php

namespace App\Services;

use RuntimeException;

class DirectPrintService
{
    private string $printerName;
    private string $sumatraPath;
    private string $linuxCommand;

    public function __construct()
    {
        $this->printerName = config('printing.printer_name');
        $this->sumatraPath = config('printing.sumatra_path');
        $this->linuxCommand = config('printing.linux_command', 'lp');
    }

    public function printPdf(string $pdfPath): void
    {
        // Normalise to Windows backslashes — Shell.Namespace fails with forward slashes
        $pdfPath = str_replace('/', DIRECTORY_SEPARATOR, $pdfPath);

        if (! file_exists($pdfPath)) {
            throw new RuntimeException("PDF not found: {$pdfPath}");
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            $this->printViaLinux($pdfPath);
        } elseif (file_exists($this->sumatraPath)) {
            $this->printViaSumatra($pdfPath);
        } else {
            $this->printViaPowerShell($pdfPath);
        }
    }

    private function printViaLinux(string $pdfPath): void
    {
        $binary = $this->linuxCommand;
        $cmd = sprintf(
            '%s -d %s %s 2>&1',
            escapeshellcmd($binary),
            escapeshellarg($this->printerName),
            escapeshellarg($pdfPath)
        );

        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0) {
            throw new RuntimeException('Linux print failed (exit '.$exitCode.'): '.implode(' | ', $output));
        }
    }

    private function printViaSumatra(string $pdfPath, string $settings = 'fit'): void
    {
        $cmd = sprintf('"%s" -print-to "%s" -print-settings "%s" -silent "%s" 2>&1',
            $this->sumatraPath,
            $this->printerName,
            $settings,
            $pdfPath
        );

        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0) {
            throw new RuntimeException('SumatraPDF failed (exit '.$exitCode.'): '.implode(' | ', $output));
        }
    }

    private function printViaPowerShell(string $pdfPath): void
    {
        $safePdf     = str_replace("'", "''", $pdfPath);
        $safePrinter = str_replace("'", "''", $this->printerName);

        $script = <<<PS1
\$ErrorActionPreference = 'Stop'
\$pdf     = '{$safePdf}'
\$printer = '{$safePrinter}'

try {
    \$shell  = New-Object -ComObject Shell.Application
    \$folder = \$shell.Namespace([System.IO.Path]::GetDirectoryName(\$pdf))
    if (\$null -eq \$folder) { throw "Shell.Namespace returned null for path: " + [System.IO.Path]::GetDirectoryName(\$pdf) }
    \$file   = \$folder.ParseName([System.IO.Path]::GetFileName(\$pdf))
    if (\$null -eq \$file) { throw "ParseName returned null for file: " + [System.IO.Path]::GetFileName(\$pdf) }
    \$file.InvokeVerbEx('printto', \$printer)
    Start-Sleep -Seconds 8
    # Verify a job was queued
    \$jobs = Get-PrintJob -PrinterName \$printer -ErrorAction SilentlyContinue
    Write-Output "Print jobs in queue: \$(\$jobs.Count)"
    exit 0
} catch {
    Write-Output "ERROR: \$_"
    exit 1
}
PS1;

        $ps1Path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'print_'.uniqid().'.ps1';
        file_put_contents($ps1Path, $script);

        $cmd = sprintf(
            '"C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe" -ExecutionPolicy Bypass -NonInteractive -WindowStyle Hidden -File "%s" 2>&1',
            $ps1Path
        );

        exec($cmd, $output, $exitCode);

        @unlink($ps1Path);

        if ($exitCode !== 0) {
            throw new RuntimeException('PowerShell print failed (exit '.$exitCode.'): '.implode(' | ', $output));
        }
    }
}
