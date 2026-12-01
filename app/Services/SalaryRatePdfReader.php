<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

class SalaryRatePdfReader
{
    public function read(string $path): array
    {
        if (! str_starts_with((string) file_get_contents($path, false, null, 0, 5), '%PDF-')) {
            $this->fail('Upload a valid salary schedule PDF.');
        }
        try {
            $config = new Config;
            $config->setDecodeMemoryLimit(30 * 1024 * 1024);
            $pages = (new Parser([], $config))->parseFile($path)->getPages();
            if (! $pages || count($pages) > 20) {
                $this->fail('Upload a PDF with 1 to 20 pages.');
            }
            $sheets = [];
            foreach ($pages as $pageIndex => $page) {
                $items = $page->getDataTm();
                if (count($items) > 20000) {
                    $this->fail('This PDF is too complex. Upload a smaller salary schedule.');
                }
                $fragments = [];
                foreach ($items as $item) {
                    $text = trim(preg_replace('/\s+/u', ' ', (string) ($item[1] ?? '')));
                    if ($text === '' || ! isset($item[0][4], $item[0][5])) {
                        continue;
                    }
                    if (mb_strlen($text) > 1000) {
                        $this->fail('A PDF text cell is too long. Upload a simpler salary table.');
                    }
                    $fragments[] = ['x' => (float) $item[0][4], 'y' => (float) $item[0][5], 'text' => $text];
                }
                if (! $fragments) {
                    $this->fail('Page '.($pageIndex + 1).' has no readable text. Use a searchable PDF; scanned images need text recognition first.');
                }
                usort($fragments, fn ($a, $b) => ($b['y'] <=> $a['y']) ?: ($a['x'] <=> $b['x']));
                $lines = [];
                foreach ($fragments as $fragment) {
                    $last = count($lines) - 1;
                    if ($last < 0 || abs($lines[$last]['y'] - $fragment['y']) > 3) {
                        $lines[] = ['y' => $fragment['y'], 'cells' => [$fragment]];
                    } else {
                        $lines[$last]['cells'][] = $fragment;
                    }
                }
                foreach ($lines as &$line) {
                    usort($line['cells'], fn ($a, $b) => $a['x'] <=> $b['x']);
                }
                unset($line);
                $header = $this->header($lines);
                if (! $header) {
                    continue;
                } // Cover pages and explanatory text do not invent salary rows.
                $columns = $header['columns'];
                $grid = [1 => array_column($columns, 'label')];
                $gradeColumn = array_search('Salary Grade', $grid[1], true);
                foreach ($lines as $lineIndex => $line) {
                    if ($lineIndex <= $header['line']) {
                        continue;
                    }
                    $values = array_fill(0, count($columns), '');
                    foreach ($line['cells'] as $cell) {
                        $nearest = 0;
                        $distance = INF;
                        foreach ($columns as $index => $column) {
                            $current = abs($column['x'] - $cell['x']);
                            if ($current < $distance) {
                                $distance = $current;
                                $nearest = $index;
                            }
                        }
                        $values[$nearest] = trim($values[$nearest].' '.$cell['text']);
                    }
                    $grade = trim($values[$gradeColumn]);
                    $hasAmount = false;
                    foreach ($columns as $index => $column) {
                        if (($column['label'] === 'Monthly Salary' || str_starts_with($column['label'], 'Step ')) && preg_match('/[0-9]/', $values[$index])) {
                            $hasAmount = true;
                        }
                    }
                    // Repeated headers, page numbers and notes are not salary records.
                    if (! preg_match('/^(?:(?:SG|Salary\s*Grade)\s*)?[0-9]+$/i', $grade) && ! $hasAmount) {
                        continue;
                    }
                    if ($grade === 'Salary Grade' || $grade === 'Grade') {
                        continue;
                    }
                    $grid[count($grid) + 1] = $values;
                    if (count($grid) > 1000) {
                        $this->fail('Split this PDF into smaller salary schedule batches.');
                    }
                }
                if (count($grid) > 1) {
                    $sheets['PDF page '.($pageIndex + 1)] = $grid;
                }
            }
            if (! $sheets) {
                $this->fail('No readable salary table found. Use a PDF with Salary Grade and Step 1–8 columns, or Salary Grade, Step and Monthly Salary columns.');
            }

            return $sheets;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            $this->fail('The salary PDF could not be read. Use an unencrypted PDF with selectable text arranged in a table.');
        }
    }

    private function header(array $lines): ?array
    {
        foreach ($lines as $lineIndex => $line) {
            $columns = [];
            $steps = [];
            foreach ($line['cells'] as $cell) {
                $key = preg_replace('/[^a-z0-9]/', '', strtolower($cell['text']));
                $label = match ($key) {
                    'salarygrade', 'grade', 'sg' => 'Salary Grade', 'year', 'salaryyear' => 'Year',
                    'step', 'salarystep' => 'Step', 'monthlysalary', 'monthlybasicsalary', 'salary', 'amount' => 'Monthly Salary', default => null,
                };
                if (preg_match('/^step([1-9][0-9]*)$/', $key, $match)) {
                    $label = 'Step '.(int) $match[1];
                }
                if ($label) {
                    $columns[] = ['x' => $cell['x'], 'label' => $label];
                }
                if (preg_match('/^(?:step)?([1-8])$/', $key, $match)) {
                    $steps[] = ['x' => $cell['x'], 'label' => 'Step '.$match[1]];
                }
            }
            $labels = array_column($columns, 'label');
            if (in_array('Salary Grade', $labels, true) && in_array('Step', $labels, true) && in_array('Monthly Salary', $labels, true)) {
                return ['line' => $lineIndex, 'columns' => $columns];
            }
            $hasExplicitStep = collect($columns)->contains(fn ($column) => str_starts_with($column['label'], 'Step '));
            if (count($steps) < 2 && ! (count($steps) === 1 && $hasExplicitStep)) {
                continue;
            }
            $gradeAnchor = null;
            foreach ($columns as $column) {
                if ($column['label'] === 'Salary Grade') {
                    $gradeAnchor = $column['x'];
                }
            }
            if ($gradeAnchor === null) {
                $firstStep = min(array_column($steps, 'x'));
                foreach (array_slice($lines, max(0, $lineIndex - 2), 5) as $nearby) {
                    if (abs($nearby['y'] - $line['y']) > 20) {
                        continue;
                    }
                    foreach ($nearby['cells'] as $cell) {
                        if ($cell['x'] < $firstStep && preg_match('/\bgrade\b/i', $cell['text'])) {
                            $gradeAnchor = $cell['x'];
                        }
                    }
                }
            }
            if ($gradeAnchor === null) {
                continue;
            }
            $columns = [['x' => $gradeAnchor, 'label' => 'Salary Grade'], ...$steps];
            usort($columns, fn ($a, $b) => $a['x'] <=> $b['x']);

            return ['line' => $lineIndex, 'columns' => $columns];
        }

        return null;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['salary_file' => $message]);
    }
}
