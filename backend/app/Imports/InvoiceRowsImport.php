<?php

namespace App\Imports;

use App\Exceptions\BusinessRuleException;
use App\Models\ExcelMapping;
use App\Models\UploadBatch;
use App\Models\UploadRow;
use App\Services\Upload\ColumnMatcher;
use App\Services\Upload\RowValidationService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;

/**
 * Chunked Excel reader: finds the header row and matches its columns to system fields
 * (see ColumnMatcher; extra columns are ignored, the whole file is rejected when a required
 * column is missing), then validates + stores one upload_rows record per data row.
 */
class InvoiceRowsImport implements ToCollection, WithChunkReading
{
    private int $rowNumber = 0;

    /** @var array<string, int> system field => column index */
    private array $fieldIndex = [];

    /** @var list<string> original header labels by column index */
    private array $headers = [];

    /** Row number of the detected header row; null until it is found. */
    private ?int $headerRowNumber = null;

    /** @var array{header_row: ?int, matched: array<string, string>, missing: list<string>, ignored: list<string>}|null */
    private ?array $columnMatches = null;

    /** @var array{header_row: ?int, matched: array<string, string>, missing: list<string>, ignored: list<string>}|null */
    private ?array $bestCandidate = null;

    private readonly ColumnMatcher $matcher;

    /** @param array<string, string> $customColumns key => name of each invoice column added by an admin */
    public function __construct(
        private readonly UploadBatch $batch,
        private readonly ExcelMapping $mapping,
        private readonly RowValidationService $validator,
        private readonly array $customColumns = [],
    ) {
        $this->matcher = new ColumnMatcher;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function collection(Collection $rows): void
    {
        $pending = [];
        $now = now();

        foreach ($rows as $row) {
            $this->rowNumber++;
            $row = $row instanceof Collection ? $row->all() : (array) $row;

            if ($this->headerRowNumber === null) {
                $this->detectHeaderRow($row);

                continue;
            }

            // Skip fully blank lines (common at the end of exported files).
            $isBlank = true;
            foreach ($row as $cell) {
                if ($cell !== null && trim((string) $cell) !== '') {
                    $isBlank = false;
                    break;
                }
            }
            if ($isBlank) {
                continue;
            }

            $raw = [];
            foreach ($this->headers as $index => $label) {
                $raw[$label] = $row[$index] ?? null;
            }

            $mapped = [];
            foreach ($this->fieldIndex as $field => $index) {
                $mapped[$field] = $row[$index] ?? null;
            }
            // Corrections accepted in the upload review (e.g. a mistyped customer code → the right one).
            foreach ((array) ($this->batch->code_fixes ?? []) as $field => $replacements) {
                $value = trim((string) ($mapped[$field] ?? ''));
                if ($value !== '' && isset($replacements[$value])) {
                    $mapped[$field] = $replacements[$value];
                }
            }
            $result = $this->validator->validate($mapped);

            $pending[] = [
                'batch_id' => $this->batch->id,
                'row_number' => $this->rowNumber,
                'invoice_no' => ($result['data']['invoice_no'] ?? '') !== '' ? $result['data']['invoice_no'] : null,
                'raw_json' => json_encode($raw, JSON_UNESCAPED_UNICODE),
                'mapped_json' => json_encode($result['data'], JSON_UNESCAPED_UNICODE),
                'status' => $result['status']->value,
                'error_messages' => json_encode($result['errors'], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($pending !== []) {
            UploadRow::insert($pending);
        }
    }

    /**
     * The column matches used for this file (header row, matched/missing/ignored columns).
     *
     * @return array{header_row: ?int, matched: array<string, string>, missing: list<string>, ignored: list<string>}|null
     */
    public function columnMatches(): ?array
    {
        return $this->columnMatches;
    }

    /**
     * Throw when no row in the first rows of the file contains all required columns.
     * The message names the best candidate row's missing columns and what was found.
     */
    public function assertHeaderFound(): void
    {
        if ($this->headerRowNumber !== null) {
            return;
        }

        $best = $this->bestCandidate;
        if ($best === null || count($best['matched']) < 2) {
            throw new BusinessRuleException(
                sprintf('Could not find the column headers in the first %d rows of the file. Required columns: %s.',
                    $this->scanLimit(), implode(', ', $this->labels(ExcelMapping::REQUIRED_FIELDS))),
                'MISSING_COLUMNS',
                ['columns' => $best, 'missing' => ExcelMapping::REQUIRED_FIELDS],
            );
        }

        $found = [];
        foreach ($best['matched'] as $field => $header) {
            $found[] = (ColumnMatcher::FIELD_LABELS[$field] ?? $this->customColumns[$field]).' ← "'.$header.'"';
        }

        throw new BusinessRuleException(
            sprintf('Missing required column(s) in file: %s. Found on row %d: %s.',
                implode(', ', $this->labels($best['missing'])), $best['header_row'], implode(', ', $found)),
            'MISSING_COLUMNS',
            ['columns' => $best, 'missing' => $best['missing']],
        );
    }

    /**
     * Check whether this row is the header row: the first row (within the scan window) that has every
     * required column. Rows above it (titles, report dates) are skipped. The best partial match is kept
     * so a clear "missing column" message can be shown when no row qualifies.
     */
    private function detectHeaderRow(array $row): void
    {
        if ($this->rowNumber > $this->scanLimit()) {
            return;
        }

        $result = $this->matcher->match($row, (array) $this->mapping->mapping, $this->customColumns);
        $candidate = [
            'header_row' => $this->rowNumber,
            'matched' => $result['matched'],
            'missing' => $result['missing'],
            'ignored' => $result['ignored'],
        ];

        if ($result['missing'] === []) {
            $this->headerRowNumber = $this->rowNumber;
            $this->headers = array_map(fn ($v) => trim((string) ($v ?? '')), array_values($row));
            $this->fieldIndex = $result['fields'];
            $this->columnMatches = $candidate;

            return;
        }

        if ($this->bestCandidate === null || count($candidate['matched']) > count($this->bestCandidate['matched'])) {
            $this->bestCandidate = $candidate;
        }
    }

    /** Header detection looks at the first rows up to 10 rows below the mapping's configured header row. */
    private function scanLimit(): int
    {
        return max(1, (int) $this->mapping->header_row) + 10;
    }

    /**
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function labels(array $fields): array
    {
        return array_map(fn (string $field) => ColumnMatcher::FIELD_LABELS[$field] ?? $field, $fields);
    }
}
