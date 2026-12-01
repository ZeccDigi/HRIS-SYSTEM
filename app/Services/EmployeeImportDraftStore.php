<?php

namespace App\Services;

use App\Models\EmployeeImportDraft;
use Illuminate\Support\Facades\DB;

class EmployeeImportDraftStore
{
    public function get(int $userId, string $key): ?array
    {
        return EmployeeImportDraft::where('user_id', $userId)->first()?->payload[$key] ?? null;
    }

    public function put(int $userId, string $key, array $value): void
    {
        DB::transaction(function () use ($userId, $key, $value) {
            $draft = EmployeeImportDraft::firstOrCreate(['user_id' => $userId], ['payload' => []]);
            $draft = EmployeeImportDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $draft->update(['payload' => [...$draft->payload, $key => $value]]);
        });
    }

    public function clear(int $userId): void
    {
        EmployeeImportDraft::where('user_id', $userId)->delete();
    }
}
