<?php
declare(strict_types=1);

namespace App\Service\Ai;

use App\Service\MeetEntries\MeetDocumentText;
use Cake\Http\ServerRequest;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * The text of a document someone gave a reading task: pasted into a box (field `text`), or a
 * PDF, Word or text file (field `file`). A file wins when both arrive.
 */
final class DocumentInput
{
    /**
     * @throws \RuntimeException A message for the person when there is nothing to read.
     */
    public static function text(ServerRequest $request, string $missing): string
    {
        $file = $request->getUploadedFile('file');
        if ($file instanceof UploadedFileInterface && $file->getError() === UPLOAD_ERR_OK) {
            $text = self::fileText($file);
        } else {
            $text = (string)$request->getData('text');
        }
        $text = trim($text);
        if (mb_strlen($text) < 20) {
            throw new RuntimeException($missing);
        }

        return $text;
    }

    private static function fileText(UploadedFileInterface $file): string
    {
        $ext = strtolower(pathinfo((string)$file->getClientFilename(), PATHINFO_EXTENSION));
        if ($ext === 'txt') {
            return (string)$file->getStream();
        }
        if (!in_array($ext, ['pdf', 'docx'], true)) {
            throw new RuntimeException(__('Only PDF, Word (.docx) and text files can be read; this one is {0}.', $ext));
        }
        // The reader goes by the extension, so the file is kept under the name tempnam() reserved
        // plus its extension, and both go afterwards.
        $reserved = (string)tempnam(TMP, 'document');
        $path = $reserved . '.' . $ext;
        try {
            $file->moveTo($path);
            $read = MeetDocumentText::read($path);
        } finally {
            foreach ([$reserved, $path] as $made) {
                if (is_file($made)) {
                    unlink($made);
                }
            }
        }
        if ($read['scanned']) {
            throw new RuntimeException(__('The PDF has no text: it is a scan. Paste its text instead.'));
        }

        return $read['text'];
    }
}
