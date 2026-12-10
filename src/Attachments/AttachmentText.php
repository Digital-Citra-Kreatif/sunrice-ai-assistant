<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Attachments;

use Illuminate\Support\Facades\Storage;
use Sunrice\Admin\Media\FileText;
use Sunrice\Admin\Media\FileTextUnavailable;
use Throwable;
use ZipArchive;

/**
 * What the model reads of a file that isn't sent as itself: the start of
 * its text (ai-assistant.attachments.text_kb), or for a spreadsheet each
 * sheet's header and first rows with the sheet and row counts. Read with
 * sunrice/admin's FileText (CSV, Excel, Word, PDF through pdftotext, text).
 */
final class AttachmentText
{
    public function for(Attachment $attachment): string
    {
        $path = $attachment->localPath();
        try {
            return in_array($attachment->extension, FileText::ROW_TYPES, true)
                ? $this->rows($path, $attachment->extension)
                : $this->text($path, $attachment->extension);
        } catch (FileTextUnavailable) {
            return '(The text of this file could not be read.)';
        } catch (Throwable $e) {
            report($e);

            return '(The text of this file could not be read.)';
        } finally {
            if ($path !== $this->diskPath($attachment)) {
                @unlink($path);
            }
        }
    }

    private function text(string $path, string $extension): string
    {
        $page = FileText::page($path, $extension, 0);
        $limit = max(1, (int) config('ai-assistant.attachments.text_kb', 24)) * 1024;
        $text = trim(mb_strcut($page['text'], 0, $limit, 'UTF-8'));
        $total = (int) ($page['total'] ?? strlen($page['text']));
        if ($text === '') {
            return '(No text found in this file.)';
        }
        if ($total > strlen($text)) {
            $text .= "\n(truncated, ".self::kb(strlen($text)).' of '.self::kb($total).')';
        }

        return $text;
    }

    private function rows(string $path, string $extension): string
    {
        $page = FileText::page($path, $extension, 0);
        $keep = max(1, (int) config('ai-assistant.attachments.sheet_rows', 30));
        $limit = max(1, (int) config('ai-assistant.attachments.text_kb', 24)) * 1024;
        $sheets = [];
        $current = '';
        foreach (explode("\n", $page['text']) as $line) {
            if (str_starts_with($line, '## Sheet: ')) {
                $current = substr($line, 10);
                $sheets[$current] = [];

                continue;
            }
            $sheets[$current][] = $line;
        }
        $names = $extension === 'xlsx' ? $this->sheetNames($path) : [];
        $partial = $page['next'] !== null;
        $out = [];
        if ($names !== []) {
            $out[] = count($names).' sheet(s): '.implode(', ', $names).'.';
        }
        $out[] = $page['total'].' row(s) in all, header rows included.';
        $bytes = 0;
        foreach ($sheets as $name => $lines) {
            $last = array_key_last($sheets) === $name;
            $count = count($lines).($partial && $last ? '+' : '');
            $shown = array_slice($lines, 0, $keep + 1);
            $out[] = ($name !== '' ? "## Sheet: {$name} ({$count} rows)" : "({$count} rows)");
            foreach ($shown as $line) {
                if ($bytes + strlen($line) > $limit) {
                    $out[] = '(truncated)';

                    break 2;
                }
                $out[] = $line;
                $bytes += strlen($line) + 1;
            }
            if (count($lines) > count($shown)) {
                $out[] = '(first '.(count($shown) - 1).' rows of '.$count.')';
            }
        }

        return implode("\n", $out);
    }

    /** @return list<string> */
    private function sheetNames(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }
        $xml = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        preg_match_all('/<(?:\w+:)?sheet\b[^>]*\bname="([^"]*)"/', $xml, $m);

        return array_map(fn (string $name) => html_entity_decode($name, ENT_QUOTES | ENT_XML1), $m[1]);
    }

    private function diskPath(Attachment $attachment): ?string
    {
        try {
            return Storage::disk($attachment->disk)->path($attachment->path);
        } catch (Throwable) {
            return null;
        }
    }

    private static function kb(int $bytes): string
    {
        return max(1, (int) round($bytes / 1024)).' KB';
    }
}
