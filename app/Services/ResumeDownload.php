<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class ResumeDownload
{
    public const BATCH_SIZE = 25;

    private const EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public static function mimeTypes(): array
    {
        return array_keys(self::EXTENSIONS);
    }

    public function name(Document $document): string
    {
        // Never put the student's original filename or private disk path into the export.
        return 'applicant-'.$document->applicant.'.'.self::EXTENSIONS[$document->mime_type];
    }

    /** @return resource Private temporary file, automatically removed when the stream closes. */
    public function file(Document $document)
    {
        $source = Storage::disk($document->disk)->readStream($document->path);
        abort_unless(is_resource($source), 404);

        try {
            $copy = tmpfile();
            if ($copy === false) {
                throw new RuntimeException('Cannot allocate a private temporary file.');
            }
            $bytes = stream_copy_to_stream($source, $copy, $document->size_bytes + 1);
            abort_unless($bytes === (int) $document->size_bytes && $bytes > 0, 409);
            rewind($copy);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $copy);
            abort_unless(hash_equals($document->sha256, hash_final($hash)), 409);
            rewind($copy);

            return $copy;
        } finally {
            fclose($source);
        }
    }

    /** @param Collection<int, Document> $documents
     *  @return resource
     */
    public function archive(Collection $documents)
    {
        $path = tempnam(sys_get_temp_dir(), 'tpms-');
        if ($path === false) {
            throw new RuntimeException('Cannot allocate a private archive.');
        }
        $sources = [];
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot open the résumé archive.');
            }
            foreach ($documents as $document) {
                // ZipArchive reads files at close. Keep handles open without buffering the batch in RAM.
                $stream = $this->file($document);
                $sources[] = $stream;
                $name = $this->name($document);
                if (! $zip->addFile(stream_get_meta_data($stream)['uri'], $name)
                    || ! $zip->setCompressionName($name, ZipArchive::CM_STORE)) {
                    throw new RuntimeException('Cannot add an approved résumé.');
                }
            }
            if (! $zip->close()) {
                throw new RuntimeException('Cannot finalize the résumé archive.');
            }
            $archive = fopen($path, 'rb');
            if ($archive === false) {
                throw new RuntimeException('Cannot read the résumé archive.');
            }

            return $archive;
        } finally {
            unset($zip);
            foreach ($sources as $source) {
                fclose($source);
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
