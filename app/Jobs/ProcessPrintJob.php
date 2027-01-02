<?php

namespace App\Jobs;

use App\Models\PrintJob;
use App\Services\DirectPrintService;
use App\Services\InvoicePrintPdfService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use Throwable;

class ProcessPrintJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 120;

    public function __construct(public int $printJobId)
    {
        //
    }

    public function handle(DirectPrintService $printer, InvoicePrintPdfService $pdfService): void
    {
        $printJob = PrintJob::query()->with('invoice')->findOrFail($this->printJobId);

        if ($printJob->status === 'printed') {
            return;
        }

        $printJob->update([
            'status' => 'printing',
            'printer_name' => config('printing.printer_name'),
            'error' => null,
            'started_at' => now(),
        ]);

        try {
            $directory = storage_path('app/print-jobs');
            File::ensureDirectoryExists($directory);

            $pdfPath = $directory.DIRECTORY_SEPARATOR.'print_job_'.$printJob->id.'.pdf';
            file_put_contents($pdfPath, $pdfService->build($printJob->invoice, $printJob->type)->output());

            $printer->printPdf($pdfPath);

            $printJob->update([
                'status' => 'printed',
                'pdf_path' => $pdfPath,
                'error' => null,
                'printed_at' => now(),
            ]);

            // The printer has no cutter: hold the next receipt or slip so this one can be torn off.
            if (in_array($printJob->type, ['thermal', 'instruction', 'combined', 'fulfillment'], true)
                && PrintJob::where('status', 'queued')->exists()) {
                Sleep::for((int) config('printing.cut_pause_seconds'))->seconds();
            }
        } catch (Throwable $e) {
            $printJob->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
