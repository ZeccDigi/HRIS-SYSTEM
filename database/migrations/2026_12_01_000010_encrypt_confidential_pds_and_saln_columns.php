<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $pdsIdColumns = [
        'gsis_id_no',
        'pagibig_id_no',
        'philhealth_no',
        'sss_no',
        'tin_no',
        'umid_no',
        'philsys_no',
    ];

    private array $salnConfidentialColumns = [
        'real_properties',
        'personal_properties',
        'liabilities',
        'business_interests',
        'relatives_in_gov',
    ];

    public function up(): void
    {
        if (Schema::hasTable('pds_personal_information')) {
            Schema::table('pds_personal_information', function (Blueprint $table) {
                foreach ($this->pdsIdColumns as $col) {
                    if (Schema::hasColumn('pds_personal_information', $col)) {
                        $table->text($col)->nullable()->change();
                    }
                }
            });

            DB::table('pds_personal_information')->orderBy('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $updates = [];
                    foreach ($this->pdsIdColumns as $col) {
                        $val = $row->{$col} ?? null;
                        if ($val === null || $val === '') {
                            continue;
                        }
                        if (! $this->isAlreadyEncrypted((string) $val)) {
                            $updates[$col] = Crypt::encryptString((string) $val);
                        }
                    }
                    if (! empty($updates)) {
                        DB::table('pds_personal_information')->where('id', $row->id)->update($updates);
                    }
                }
            });
        }

        if (Schema::hasTable('salns')) {
            Schema::table('salns', function (Blueprint $table) {
                foreach ($this->salnConfidentialColumns as $col) {
                    if (Schema::hasColumn('salns', $col)) {
                        $table->longText($col)->nullable()->change();
                    }
                }
            });

            DB::table('salns')->orderBy('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $updates = [];
                    foreach ($this->salnConfidentialColumns as $col) {
                        $val = $row->{$col} ?? null;
                        if ($val === null || $val === '') {
                            continue;
                        }
                        if (! $this->isAlreadyEncrypted((string) $val)) {
                            $updates[$col] = Crypt::encryptString((string) $val);
                        }
                    }
                    if (! empty($updates)) {
                        DB::table('salns')->where('id', $row->id)->update($updates);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Intentionally left non-destructive so encrypted records are not silently truncated.
    }

    private function isAlreadyEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
