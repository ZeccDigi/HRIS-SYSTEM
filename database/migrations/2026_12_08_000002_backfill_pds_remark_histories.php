<?php

use App\Support\ApproverRemark;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('document_remark_histories') || ! Schema::hasTable('pds_section_reviews')) {
            return;
        }

        $validUserIds = Schema::hasTable('users')
            ? DB::table('users')->pluck('id')->flip()->all()
            : [];

        $currentYear = (int) now()->year;

        $reviews = DB::table('pds_section_reviews')
            ->join('employees', 'employees.id', '=', 'pds_section_reviews.employee_id')
            ->select([
                'pds_section_reviews.employee_id',
                'pds_section_reviews.section_name',
                'pds_section_reviews.status',
                'pds_section_reviews.remarks',
                'pds_section_reviews.reviewed_by_id',
                'pds_section_reviews.created_at',
                'pds_section_reviews.updated_at',
                'employees.pds_record_year',
            ])
            ->whereNotNull('pds_section_reviews.remarks')
            ->where('pds_section_reviews.remarks', '!=', '')
            ->orderBy('pds_section_reviews.id')
            ->get();

        foreach ($reviews as $row) {
            $remark = ApproverRemark::visible($row->remarks);
            if ($remark === null) {
                continue;
            }

            $recordYear = (int) ($row->pds_record_year ?: $currentYear);
            $action = strtolower((string) $row->status) === 'approved' ? 'approved' : 'returned';
            $reviewerId = ($row->reviewed_by_id && isset($validUserIds[$row->reviewed_by_id]))
                ? (int) $row->reviewed_by_id
                : null;
            $timestamp = $row->updated_at ?: ($row->created_at ?: now());

            $exists = DB::table('document_remark_histories')
                ->where('employee_id', $row->employee_id)
                ->where('document_type', 'pds')
                ->where('record_year', $recordYear)
                ->where('section_name', $row->section_name)
                ->where('action', $action)
                ->where('remarks', $remark)
                ->exists();

            if (! $exists) {
                DB::table('document_remark_histories')->insert([
                    'employee_id' => $row->employee_id,
                    'document_type' => 'pds',
                    'record_year' => $recordYear,
                    'section_name' => $row->section_name,
                    'action' => $action,
                    'remarks' => $remark,
                    'reviewed_by_id' => $reviewerId,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);
            }
        }

        if (Schema::hasTable('pds_snapshots')) {
            $snapshots = DB::table('pds_snapshots')
                ->join('employees', 'employees.id', '=', 'pds_snapshots.employee_id')
                ->select([
                    'pds_snapshots.employee_id',
                    'pds_snapshots.year',
                    'pds_snapshots.reviews',
                    'pds_snapshots.updated_at',
                ])
                ->whereNotNull('pds_snapshots.reviews')
                ->get();

            foreach ($snapshots as $snapshot) {
                $snapshotReviews = is_string($snapshot->reviews)
                    ? (json_decode($snapshot->reviews, true) ?: [])
                    : [];

                foreach ($snapshotReviews as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $remark = ApproverRemark::visible($item['remarks'] ?? null);
                    $sectionName = trim((string) ($item['section_name'] ?? ''));
                    if ($remark === null || $sectionName === '') {
                        continue;
                    }

                    $recordYear = (int) ($snapshot->year ?: $currentYear);
                    $action = strtolower((string) ($item['status'] ?? '')) === 'approved' ? 'approved' : 'returned';
                    $rawReviewer = $item['reviewed_by_id'] ?? null;
                    $reviewerId = ($rawReviewer && isset($validUserIds[$rawReviewer]))
                        ? (int) $rawReviewer
                        : null;
                    $timestamp = ! empty($item['updated_at'])
                        ? Carbon::parse($item['updated_at'])->toDateTimeString()
                        : ($snapshot->updated_at ?: now());

                    $exists = DB::table('document_remark_histories')
                        ->where('employee_id', $snapshot->employee_id)
                        ->where('document_type', 'pds')
                        ->where('record_year', $recordYear)
                        ->where('section_name', $sectionName)
                        ->where('action', $action)
                        ->where('remarks', $remark)
                        ->exists();

                    if (! $exists) {
                        DB::table('document_remark_histories')->insert([
                            'employee_id' => $snapshot->employee_id,
                            'document_type' => 'pds',
                            'record_year' => $recordYear,
                            'section_name' => $sectionName,
                            'action' => $action,
                            'remarks' => $remark,
                            'reviewed_by_id' => $reviewerId,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive backfill migration.
    }
};
