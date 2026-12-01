<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

class EmployeeImportPdfReader
{
    public function read(string $path): array
    {
        if (!str_starts_with((string) file_get_contents($path, false, null, 0, 5), '%PDF-')) {
            $this->fail('This is not a valid PDF. Upload an XLSX workbook or a PDF employee table.');
        }
        try {
            $config = new Config();
            $config->setDecodeMemoryLimit(30 * 1024 * 1024);
            $document = (new Parser([], $config))->parseFile($path);
            $pages = $document->getPages();
            if (!$pages || count($pages) > 20) $this->fail('Upload a PDF with 1 to 20 pages per batch.');
            $grid = [];
            $reference = null;
            foreach ($pages as $pageNumber => $page) {
                $items = $page->getDataTm();
                if (count($items) > 20000) $this->fail('The PDF is too complex. Upload a smaller employee table or use XLSX.');
                $fragments = [];
                foreach ($items as $item) {
                    $text = trim(preg_replace('/\s+/u', ' ', (string) ($item[1] ?? '')));
                    if ($text === '' || !isset($item[0][4], $item[0][5])) continue;
                    if (mb_strlen($text) > 1000) $this->fail('A PDF text cell is too long. Use a simpler table or XLSX.');
                    $fragments[] = ['x' => (float) $item[0][4], 'y' => (float) $item[0][5], 'text' => $text];
                }
                if (!$fragments) {
                    $number = $pageNumber + 1;
                    $this->fail("PDF page {$number} has no readable text. Image-only scans need text recognition (OCR). Use a searchable PDF or XLSX, and remove blank pages.");
                }
                usort($fragments, fn ($left, $right) => ($right['y'] <=> $left['y']) ?: ($left['x'] <=> $right['x']));
                $lines = [];
                foreach ($fragments as $fragment) {
                    $last = count($lines) - 1;
                    if ($last < 0 || abs($lines[$last]['y'] - $fragment['y']) > 3) {
                        $lines[] = ['y' => $fragment['y'], 'cells' => [$fragment]];
                    } else $lines[$last]['cells'][] = $fragment;
                }
                $header = null;
                $score = -1;
                $reader = app(EmployeeImportSheetReader::class);
                foreach ($lines as $index => &$line) {
                    usort($line['cells'], fn ($left, $right) => $left['x'] <=> $right['x']);
                    if (count($line['cells']) < 2) continue;
                    $fields = array_unique(array_filter(array_map(fn ($cell) => $reader->field($cell['text']), $line['cells'])));
                    $current = count($fields) * 100 + min(count($line['cells']), 50);
                    if ($current > $score) { $score = $current; $header = $index; }
                }
                unset($line);
                if ($header === null) $this->fail('No usable PDF table columns were detected. Use a PDF with selectable text arranged in columns, or upload XLSX.');
                $anchors = array_column($lines[$header]['cells'], 'x');
                if (count($anchors) > EmployeeImportSheetReader::MAX_COLUMNS) $this->fail('The PDF has too many columns. Upload a simpler table or XLSX.');
                $labels = array_column($lines[$header]['cells'], 'text');
                if ($reference === null) $reference = $labels;
                elseif ($this->signature($labels) !== $this->signature($reference)) {
                    $this->fail('PDF pages use different table headings. Upload each table separately or combine the employee list in XLSX.');
                }
                foreach ($lines as $index => $line) {
                    // Page titles above repeated headings are not employee rows.
                    if ($pageNumber > 0 && $index < $header) continue;
                    $values = array_fill(0, count($anchors), '');
                    foreach ($line['cells'] as $cell) {
                        $column = 0;
                        foreach ($anchors as $candidate => $x) {
                            if ($cell['x'] + 3 >= $x) $column = $candidate;
                        }
                        $values[$column] = trim($values[$column].' '.$cell['text']);
                    }
                    if ($pageNumber > 0 && $this->signature($values) === $this->signature($reference)) continue;
                    foreach ($values as $value) if (mb_strlen($value) > 1000) $this->fail('A PDF table cell is too long. Use XLSX for this list.');
                    $grid[count($grid) + 1] = $values;
                    if (count($grid) > EmployeeImportSheetReader::MAX_ROWS) $this->fail('The PDF contains too many text rows. Split it into smaller batches.');
                }
            }
            return ['PDF Employee List' => $grid];
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            $this->fail('The PDF could not be read. Use an unencrypted PDF with selectable text, or upload the original XLSX file.');
        }
    }

    private function signature(array $values): array
    {
        return array_map(fn ($value) => strtolower(trim(preg_replace('/\s+/', ' ', $value))), $values);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
