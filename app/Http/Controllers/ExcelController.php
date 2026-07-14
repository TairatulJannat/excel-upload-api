<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\SalaryImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExcelController extends Controller
{
    private const PROCESS_SALARY_USER = 'SYSADM';

    public function upload(Request $request)
    {
        try {
            $request->validate([
                'file' => 'required|file|mimes:xlsx,xls'
            ]);

            $file = $request->file('file');

            DB::connection('oracle')->transaction(function () use ($file) {
                DB::connection('oracle')->table('stlbas.emp_sal_trans')->delete();
                // Let Laravel-Excel auto-detect file type (xlsx/xls).
                Excel::import(new SalaryImport('oracle'), $file);
            });

            return response()->json([
                'status' => true,
                'message' => 'Excel uploaded and data inserted successfully'
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->validator->errors()->first('file') ?: 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function runScript(Request $request)
    {
        try {
            $pUser = self::PROCESS_SALARY_USER;
            $diagnostics = $this->getEmpSalTransDiagnostics();

            $hasInvalidRows = ($diagnostics['remarks_null_or_invalid_debcre_count'] ?? 0) > 0;
            $check1Balanced = (bool) ($diagnostics['check_1']['is_balanced'] ?? false);
            $check2Balanced = (bool) ($diagnostics['check_2']['is_balanced'] ?? false);

            if ($hasInvalidRows || ! $check1Balanced || ! $check2Balanced) {
                $check1Diff = (float) ($diagnostics['check_1']['difference'] ?? 0);
                $check2Diff = (float) ($diagnostics['check_2']['difference'] ?? 0);

                return response()->json([
                    'status' => false,
                    'message' => 'Debit-Credit validation failed in EMP_SAL_TRANS.',
                    'detail' => 'Debit-Credit validation failed in EMP_SAL_TRANS',
                    'diagnostics' => $diagnostics,
                ], 422);
            }

            $this->executeProcessSalaryWithAutoDeploy($pUser);

            return response()->json([
                'status' => true,
                'message' => 'Script executed on process_salary successfully!'
            ]);
        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();

            if (str_contains($errorMessage, 'ORA-20009')) {
                return response()->json([
                    'status' => false,
                    'message' => 'Debit-Credit validation failed in EMP_SAL_TRANS.',
                    'detail' => 'Debit-Credit validation failed in EMP_SAL_TRANS. Please review uploaded data and diagnostics.',
                    'oracle_error' => $errorMessage,
                    'diagnostics' => $this->getEmpSalTransDiagnostics()
                ], 422);
            }

            if (str_contains($errorMessage, 'ORA-20010')) {
                $missingAccounts = $this->getMissingActypeAccounts();

                return response()->json([
                    'status' => false,
                    'message' => 'Cannot insert NULL ACTYPE into STFETRAND.',
                    'detail' => 'Cannot insert NULL ACTYPE into STFETRAND. Some ACTNUM rows are missing active account master setup in STFACMAS.',
                    'oracle_error' => $errorMessage,
                    'diagnostics' => [
                        'missing_actype_accounts' => $missingAccounts,
                        'fix_sql_templates' => $this->buildMissingActypeFixSqlTemplates($missingAccounts),
                    ],
                ], 422);
            }

            if (str_contains($errorMessage, 'ORA-01400') && str_contains($errorMessage, 'STFETRAND"."ACTYPE')) {
                $missingAccounts = $this->getMissingActypeAccounts();

                return response()->json([
                    'status' => false,
                    'message' => 'Cannot insert NULL ACTYPE into STFETRAND.',
                    'detail' => 'Cannot insert NULL ACTYPE into STFETRAND. Some ACTNUM rows are missing active account master setup in STFACMAS.',
                    'oracle_error' => $errorMessage,
                    'diagnostics' => [
                        'missing_actype_accounts' => $missingAccounts,
                        'fix_sql_templates' => $this->buildMissingActypeFixSqlTemplates($missingAccounts),
                    ],
                ], 422);
            }

            if ($this->isAccountLockedError($errorMessage)) {
                $lockedAccounts = $this->getLockedAccountCandidates();
                $lockedAccount = $lockedAccounts[0] ?? null;
                
                $message = 'Account is currently locked.';
                $detail = 'Account is currently locked in the database trigger.';
                
                if ($lockedAccount) {
                    $accountText = "{$lockedAccount['actnum']} ({$lockedAccount['empname']}, {$lockedAccount['debcre']}, {$lockedAccount['row_count']} rows)";
                    $message .= ' Locked account: ' . $accountText;
                    $detail .= ' Locked account: ' . $accountText;
                }
                
                return response()->json([
                    'status' => false,
                    'message' => $message,
                    'detail' => $detail,
                    'oracle_error' => $errorMessage,
                    // 'diagnostics' => [
                    //     'locked_account_candidates' => $lockedAccounts,
                    // ],
                ], 423);
            }

            return response()->json([
                'status' => false,
                'message' => $errorMessage,
                'detail' => $errorMessage
            ], 500);
        }
    }

    private function isProcessSalaryMissing(string $errorMessage): bool
    {
        return str_contains($errorMessage, 'PLS-00201') && str_contains($errorMessage, 'PROCESS_SALARY');
    }

    private function isProcessSalarySignatureMismatch(string $errorMessage): bool
    {
        return (str_contains($errorMessage, 'PLS-00306')
                || str_contains($errorMessage, 'PLS-00225'))
            && str_contains($errorMessage, 'PROCESS_SALARY');
    }

    private function isActypeNullInsertError(string $errorMessage): bool
    {
        return str_contains($errorMessage, 'ORA-01400')
            && str_contains($errorMessage, 'STFETRAND"."ACTYPE');
    }

    private function isAccountLockedError(string $errorMessage): bool
    {
        return str_contains($errorMessage, 'ORA-20001')
            && (
                str_contains($errorMessage, 'Account is currently locked')
                || str_contains($errorMessage, 'locked, try later')
                || str_contains($errorMessage, 'DBT_STFETRAN_BIUD')
            );
    }

    private function executeProcessSalaryWithAutoDeploy(string $pUser): void
    {
        try {
            DB::connection('oracle')->statement(
                'BEGIN process_salary(:p_user, :p_dry_run); END;',
                [
                    'p_user' => $pUser,
                    'p_dry_run' => 'N',
                ]
            );

            return;
        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();

            if (! $this->isProcessSalaryMissing($errorMessage)
                && ! $this->isProcessSalarySignatureMismatch($errorMessage)
                && ! str_contains($errorMessage, 'PLS-00225')) {
                throw $e;
            }
        }

     
        $this->createOrReplaceProcessSalary();

        try {
            DB::connection('oracle')->statement(
                'BEGIN process_salary(:p_user, :p_dry_run); END;',
                [
                    'p_user' => $pUser,
                    'p_dry_run' => 'N',
                ]
            );

            return;
        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();

            if (! $this->isProcessSalarySignatureMismatch($errorMessage)) {
                throw $e;
            }
        }

        // Last-resort compatibility for environments that still expose a legacy one-parameter signature.
        DB::connection('oracle')->statement(
            'BEGIN process_salary(:p_user); END;',
            [
                'p_user' => $pUser,
            ]
        );
    }

    private function createOrReplaceProcessSalary(): void
    {
        $sqlFilePath = base_path('database/procedures/process_salary.sql');

        if (! file_exists($sqlFilePath)) {
            throw new \RuntimeException('SQL file not found: database/procedures/process_salary.sql');
        }

        $sql = file_get_contents($sqlFilePath);

        if ($sql === false || trim($sql) === '') {
            throw new \RuntimeException('SQL file is empty: database/procedures/process_salary.sql');
        }

        DB::connection('oracle')->unprepared($sql);
    }

    private function getEmpSalTransDiagnostics(): array
    {
        $conn = DB::connection('oracle');

        $remarksNullRow = $conn->table('stlbas.emp_sal_trans')
            ->selectRaw("COUNT(1) AS cnt")
            ->where(function ($q) {
                $q->whereNull('remarks')
                    ->orWhereNotIn('debcre', ['D', 'B', 'C']);
            })
            ->first();

        $dDebitRow = $conn->table('stlbas.emp_sal_trans')
            ->selectRaw("NVL(SUM(NVL(debitamt,0)),0) AS total")
            ->where('debcre', 'D')
            ->first();

        $bCreditRow = $conn->table('stlbas.emp_sal_trans')
            ->selectRaw("NVL(SUM(NVL(creditamt,0)),0) AS total")
            ->where('debcre', 'B')
            ->first();

        $bDebitRow = $conn->table('stlbas.emp_sal_trans')
            ->selectRaw("NVL(SUM(NVL(debitamt,0)),0) AS total")
            ->where('debcre', 'B')
            ->first();

        $cCreditRow = $conn->table('stlbas.emp_sal_trans')
            ->selectRaw("NVL(SUM(NVL(creditamt,0)),0) AS total")
            ->where('debcre', 'C')
            ->first();

        $totalsByDebcre = $conn->table('stlbas.emp_sal_trans')
            ->selectRaw("DEBCRE, COUNT(1) AS row_count, NVL(SUM(NVL(debitamt,0)),0) AS total_debit, NVL(SUM(NVL(creditamt,0)),0) AS total_credit")
            ->groupBy('debcre')
            ->orderBy('debcre')
            ->get()
            ->map(function ($row) {
                return [
                    'debcre' => $row->debcre,
                    'row_count' => (int) ($row->row_count ?? 0),
                    'total_debit' => (float) ($row->total_debit ?? 0),
                    'total_credit' => (float) ($row->total_credit ?? 0),
                ];
            })
            ->values()
            ->all();

        $sumDebitForD = (float) ($dDebitRow->total ?? 0);
        $sumCreditForB = (float) ($bCreditRow->total ?? 0);
        $sumDebitForB = (float) ($bDebitRow->total ?? 0);
        $sumCreditForC = (float) ($cCreditRow->total ?? 0);

        $check1Difference = $sumDebitForD - $sumCreditForB;
        $check2Difference = $sumDebitForB - $sumCreditForC;

        $accountWiseDvsB = $conn->table('stlbas.emp_sal_trans')
            ->selectRaw("actnum, NVL(SUM(CASE WHEN debcre = 'D' THEN NVL(debitamt,0) ELSE 0 END),0) AS debit_d, NVL(SUM(CASE WHEN debcre = 'B' THEN NVL(creditamt,0) ELSE 0 END),0) AS credit_b")
            ->groupBy('actnum')
            ->havingRaw("NVL(SUM(CASE WHEN debcre = 'D' THEN NVL(debitamt,0) ELSE 0 END),0) <> NVL(SUM(CASE WHEN debcre = 'B' THEN NVL(creditamt,0) ELSE 0 END),0)")
            ->orderByRaw("ABS(NVL(SUM(CASE WHEN debcre = 'D' THEN NVL(debitamt,0) ELSE 0 END),0) - NVL(SUM(CASE WHEN debcre = 'B' THEN NVL(creditamt,0) ELSE 0 END),0)) DESC")
            ->limit(20)
            ->get()
            ->map(function ($row) {
                $debitD = (float) ($row->debit_d ?? 0);
                $creditB = (float) ($row->credit_b ?? 0);

                return [
                    'actnum' => $row->actnum,
                    'debit_d' => $debitD,
                    'credit_b' => $creditB,
                    'difference' => $debitD - $creditB,
                ];
            })
            ->values()
            ->all();

        $accountWiseBvsC = $conn->table('stlbas.emp_sal_trans')
            ->selectRaw("actnum, NVL(SUM(CASE WHEN debcre = 'B' THEN NVL(debitamt,0) ELSE 0 END),0) AS debit_b, NVL(SUM(CASE WHEN debcre = 'C' THEN NVL(creditamt,0) ELSE 0 END),0) AS credit_c")
            ->groupBy('actnum')
            ->havingRaw("NVL(SUM(CASE WHEN debcre = 'B' THEN NVL(debitamt,0) ELSE 0 END),0) <> NVL(SUM(CASE WHEN debcre = 'C' THEN NVL(creditamt,0) ELSE 0 END),0)")
            ->orderByRaw("ABS(NVL(SUM(CASE WHEN debcre = 'B' THEN NVL(debitamt,0) ELSE 0 END),0) - NVL(SUM(CASE WHEN debcre = 'C' THEN NVL(creditamt,0) ELSE 0 END),0)) DESC")
            ->limit(20)
            ->get()
            ->map(function ($row) {
                $debitB = (float) ($row->debit_b ?? 0);
                $creditC = (float) ($row->credit_c ?? 0);

                return [
                    'actnum' => $row->actnum,
                    'debit_b' => $debitB,
                    'credit_c' => $creditC,
                    'difference' => $debitB - $creditC,
                ];
            })
            ->values()
            ->all();

        return [
            'remarks_null_or_invalid_debcre_count' => (int) ($remarksNullRow->cnt ?? 0),
            'check_1' => [
                'sum_debit_for_D' => $sumDebitForD,
                'sum_credit_for_B' => $sumCreditForB,
                'difference' => $check1Difference,
                'is_balanced' => $check1Difference == 0.0,
            ],
            'check_2' => [
                'sum_debit_for_B' => $sumDebitForB,
                'sum_credit_for_C' => $sumCreditForC,
                'difference' => $check2Difference,
                'is_balanced' => $check2Difference == 0.0,
            ],
            'totals_by_debcre' => $totalsByDebcre,
            'top_mismatch_by_actnum' => [
                'd_vs_b_credit' => $accountWiseDvsB,
                'b_debit_vs_c_credit' => $accountWiseBvsC,
            ],
        ];
    }
    private function getMissingActypeAccounts(): array
    {
        $conn = DB::connection('oracle');

        return $conn->table('stlbas.emp_sal_trans as e')
            ->selectRaw("e.actnum, SUBSTR(e.actnum, 1, 3) AS brancd, e.debcre, COUNT(1) AS row_count")
            ->whereIn('e.debcre', ['D', 'B', 'C'])
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('stlbas.stfacmas as m')
                    ->whereColumn('m.actnum', 'e.actnum')
                    ->whereRaw('m.brancd = SUBSTR(e.actnum, 1, 3)')
                    ->whereNotIn('m.acstat', ['CLS', 'TRF'])
                    ->whereNotNull('m.actype');
            })
            ->groupBy('e.actnum', DB::raw('SUBSTR(e.actnum, 1, 3)'), 'e.debcre')
            ->orderByDesc('row_count')
            ->limit(100)
            ->get()
            ->map(function ($row) {
                return [
                    'actnum' => $row->actnum,
                    'brancd' => $row->brancd,
                    'debcre' => $row->debcre,
                    'row_count' => (int) ($row->row_count ?? 0),
                ];
            })
            ->values()
            ->all();
    }

    private function getLockedAccountCandidates(): array
    {
        $conn = DB::connection('oracle');

        return $conn->table('stlbas.emp_sal_trans as e')
            ->selectRaw("e.actnum, SUBSTR(e.actnum, 1, 3) AS brancd, e.empname, e.debcre, COUNT(1) AS row_count")
            ->whereIn('e.debcre', ['D', 'B', 'C'])
            ->groupBy('e.actnum', DB::raw('SUBSTR(e.actnum, 1, 3)'), 'e.empname', 'e.debcre')
            ->orderByDesc('row_count')
            ->orderBy('e.actnum')
            ->limit(50)
            ->get()
            ->map(function ($row) {
                return [
                    'actnum' => $row->actnum,
                    'brancd' => $row->brancd,
                    'empname' => $row->empname,
                    'debcre' => $row->debcre,
                    'row_count' => (int) ($row->row_count ?? 0),
                ];
            })
            ->values()
            ->all();
    }

    private function buildMissingActypeFixSqlTemplates(array $missingAccounts): array
    {
        $templates = [];
        $seen = [];

        foreach ($missingAccounts as $row) {
            $actnum = (string) ($row['actnum'] ?? '');
            $brancd = (string) ($row['brancd'] ?? '');

            if ($actnum === '' || $brancd === '') {
                continue;
            }

            $key = $brancd . '|' . $actnum;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $templates[] = sprintf(
                "MERGE INTO stlbas.stfacmas m USING (SELECT '%s' AS brancd, '%s' AS actnum FROM dual) s ON (m.brancd = s.brancd AND m.actnum = s.actnum) WHEN MATCHED THEN UPDATE SET m.acstat = 'ACT', m.actype = NVL(m.actype, '<SET_ACTYPE>') WHEN NOT MATCHED THEN INSERT (brancd, actnum, acstat, actype) VALUES (s.brancd, s.actnum, 'ACT', '<SET_ACTYPE>');",
                str_replace("'", "''", $brancd),
                str_replace("'", "''", $actnum)
            );
        }

        return $templates;
    }

    public function deleteExcelData(Request $request)
    {
        try {
            DB::connection('oracle')->transaction(function () {
                DB::connection('oracle')->table('stlbas.emp_sal_trans')
                    ->delete();
            });

            return response()->json([
                'status' => true,
                'message' => 'Excel data deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'error' => $e->getMessage()
            ], 500);
        }
    }
}