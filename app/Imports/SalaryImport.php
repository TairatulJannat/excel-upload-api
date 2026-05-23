<?php

namespace App\Imports;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class SalaryImport implements ToCollection
{
    private string $connection;
    private string $table;
    private ?array $columnMap = null;

    private const DEFAULT_INDEX_MAP = [
        'EMPNAME' => 0,
        'ACTNUM' => 1,
        'DEBCRE' => 2,
        'DEBITAMT' => 3,
        'CREDITAMT' => 4,
        'CHQSER' => 5,
        'CHQNUM' => 6,
        'CHQDAT' => 7,
        'REMARKS' => 8,
    ];

    public function __construct(string $connection = 'oracle', string $table = 'EMP_SAL_TRANS')
    {
        $this->connection = $connection;
        $this->table = $table;
    }

    public function collection(Collection $rows)
    {
        $payload = [];

        foreach ($rows as $index => $row) {

            if ($this->columnMap === null && $this->isHeaderRow($row)) {
                $this->columnMap = $this->buildHeaderMap($row);
                continue;
            }

            // Skip first row only when it looks like a header row.
            if ($index === 0 && $this->isHeaderRow($row)) {
                continue;
            }

            // skip empty row
            if ($this->isEmptyRow($row)) {
                continue;
            }

            $empName = trim((string)($this->getCellValue($row, 'EMPNAME') ?? ''));
            $actNum = trim((string)($this->getCellValue($row, 'ACTNUM') ?? ''));

            // Guard against shifted columns / malformed rows.
            if ($empName === '' && $actNum === '') {
                continue;
            }

            $payload[] = [
                'EMPNAME'  => $empName,
                'ACTNUM'   => $actNum,
                'DEBCRE'   => $this->normalizeDebCre($this->getCellValue($row, 'DEBCRE')),
                'DEBITAMT' => $this->normalizeNumber($this->getCellValue($row, 'DEBITAMT')),
                'CREDITAMT' => $this->normalizeNumber($this->getCellValue($row, 'CREDITAMT')),
                'CHQSER'   => trim((string)($this->getCellValue($row, 'CHQSER') ?? '')),
                'CHQNUM'   => trim((string)($this->getCellValue($row, 'CHQNUM') ?? '')),
                'CHQDAT'   => $this->normalizeDate($this->getCellValue($row, 'CHQDAT')),
                'REMARKS'  => trim((string)($this->getCellValue($row, 'REMARKS') ?? '')),
            ];

            // batch insert (500 rows)
            if (count($payload) >= 500) {
                DB::connection($this->connection)->table($this->table)->insert($payload);
                $payload = [];
            }
        }

        // insert remaining
        if (!empty($payload)) {
            DB::connection($this->connection)->table($this->table)->insert($payload);
        }
    }

    private function normalizeNumber($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) str_replace(',', '', (string)$value);
    }

    private function normalizeDate($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Excel numeric date
        if (is_numeric($value)) {
            return Carbon::instance(
                Date::excelToDateTimeObject((float)$value)
            )->startOfDay();
        }

        // String date (example: 1-Jan-2026)
        return Carbon::parse((string)$value)->startOfDay();
    }

    private function isHeaderRow($row): bool
    {
        if (!is_iterable($row)) {
            return false;
        }

        $normalizedCells = [];
        foreach ($row as $cell) {
            $normalizedCells[] = $this->normalizeHeaderName($cell);
        }

        $required = ['ACTNUM', 'DEBCRE'];
        foreach ($required as $header) {
            if (in_array($header, $normalizedCells, true)) {
                return true;
            }
        }

        $firstCell = $normalizedCells[0] ?? '';

        return in_array($firstCell, ['EMPNAME', 'NAME'], true);
    }

    private function buildHeaderMap($row): array
    {
        $map = [];
        foreach ($row as $index => $cell) {
            $map[$this->normalizeHeaderName($cell)] = $index;
        }

        return $map;
    }

    private function getCellValue($row, string $field)
    {
        if ($this->columnMap !== null) {
            $candidates = $this->headerCandidates($field);
            foreach ($candidates as $candidate) {
                if (array_key_exists($candidate, $this->columnMap)) {
                    $idx = $this->columnMap[$candidate];
                    return $row[$idx] ?? null;
                }
            }
        }

        $defaultIndex = self::DEFAULT_INDEX_MAP[$field] ?? null;

        return $defaultIndex !== null ? ($row[$defaultIndex] ?? null) : null;
    }

    private function normalizeDebCre($value): ?string
    {
        $raw = strtoupper(trim((string)($value ?? '')));

        if ($raw === '') {
            return null;
        }

        return match ($raw) {
            'D', 'DR', 'DEB', 'DEBIT' => 'D',
            'C', 'CR', 'CRE', 'CREDIT' => 'C',
            'B', 'BOTH' => 'B',
            default => substr($raw, 0, 1),
        };
    }

    private function normalizeHeaderName($value): string
    {
        $normalized = strtoupper(trim((string)($value ?? '')));
        $normalized = str_replace([' ', '-', '/'], '_', $normalized);

        return preg_replace('/[^A-Z0-9_]/', '', $normalized) ?? '';
    }

    private function headerCandidates(string $field): array
    {
        return match ($field) {
            'EMPNAME' => ['EMPNAME', 'EMP_NAME', 'NAME'],
            'ACTNUM' => ['ACTNUM', 'ACCOUNT', 'ACCOUNT_NO', 'AC_NO'],
            'DEBCRE' => ['DEBCRE', 'DRCR', 'DR_CR', 'DEBIT_CREDIT', 'DBCR'],
            'DEBITAMT' => ['DEBITAMT', 'DEBIT_AMOUNT', 'DEBIT', 'DRAMT', 'DR_AMOUNT'],
            'CREDITAMT' => ['CREDITAMT', 'CREDIT_AMOUNT', 'CREDIT', 'CRAMT', 'CR_AMOUNT'],
            'CHQSER' => ['CHQSER', 'CHEQUE_SERIES', 'CHQ_SERIES'],
            'CHQNUM' => ['CHQNUM', 'CHEQUE_NO', 'CHEQUE_NUMBER', 'CHQ_NO'],
            'CHQDAT' => ['CHQDAT', 'CHQDATE', 'CHEQUE_DATE', 'DATE'],
            'REMARKS' => ['REMARKS', 'REMARK', 'NARRATION'],
            default => [$field],
        };
    }

    private function isEmptyRow($row): bool
    {
        if (!is_iterable($row)) {
            return true;
        }

        foreach ($row as $cell) {
            if (trim((string)($cell ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }
}