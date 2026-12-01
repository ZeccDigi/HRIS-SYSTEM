<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\CtoRequest;
use App\Models\TravelOrder;
use App\Models\PdsTraining;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SupportingDocumentController extends Controller
{
    public function __invoke(Request $request)
    {
        $path = $request->query('path');
        abort_unless(is_string($path) && strlen($path) <= 512 && preg_match('~^(leave-attachments|cto-attachments|travel-order-attachments|travel-accomplishment-reports|pds-training-attachments)/[a-zA-Z0-9_.-]+$~D', $path), 404);
        [$folder] = explode('/', $path);
        $record = match ($folder) {
            'leave-attachments' => $this->jsonAttachmentRecord(LeaveRequest::class, 'attachment_path', 'attachments', $path),
            'cto-attachments' => $this->jsonAttachmentRecord(CtoRequest::class, 'attachment_path', 'attachments', $path),
            'travel-order-attachments' => $this->jsonAttachmentRecord(TravelOrder::class, 'attachment_path', 'attachments', $path),
            'travel-accomplishment-reports' => $this->jsonAttachmentRecord(TravelOrder::class, 'tar_attachment_path', 'tar_attachment_paths', $path),
            'pds-training-attachments' => PdsTraining::where('attachment_path', $path)->first() ?? $this->trainingSnapshot($path),
        };
        $role = strtolower($request->user()->role);
        $employee = $request->user()->employee;
        $owner = (int) $record->employee_id === (int) $employee?->id;
        $hr = in_array($role, ['admin', 'hrstaff', 'regionaldirector'], true);
        $chief = $role === 'chief' && $folder !== 'pds-training-attachments' && filled($employee?->division)
            && strcasecmp(trim($employee->division), trim((string) $record->employee?->division)) === 0;
        $recordsOfficer = $role === 'recordofficer' && $record instanceof TravelOrder;
        abort_unless($owner || $hr || $chief || $recordsOfficer, 403);
        $disk = Storage::disk('documents');
        abort_unless($disk->exists($path), 404);
        $filename = $this->resolveFilename($record, $path);
        return $disk->response($path, $filename, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    private function jsonAttachmentRecord(string $modelClass, string $singleColumn, string $jsonColumn, string $path)
    {
        $direct = $modelClass::withTrashed()->where($singleColumn, $path)->first();
        if ($direct) {
            return $direct;
        }

        $table = (new $modelClass())->getTable();
        if (\Illuminate\Support\Facades\Schema::hasColumn($table, $jsonColumn)) {
            foreach ($modelClass::withTrashed()->whereNotNull($jsonColumn)->cursor() as $record) {
                foreach ((array) $record->{$jsonColumn} as $item) {
                    $itemPath = is_array($item) ? ($item['path'] ?? null) : (is_string($item) ? $item : null);
                    if ($itemPath === $path) {
                        return $record;
                    }
                }
            }
        }

        abort(404);
    }

    private function resolveFilename($record, string $path): string
    {
        if (method_exists($record, 'allAttachments')) {
            foreach ($record->allAttachments() as $item) {
                if (($item['path'] ?? null) === $path && ! empty($item['name'])) {
                    return $item['name'];
                }
            }
        }

        if ($record instanceof TravelOrder) {
            foreach ($record->tar_attachment_list as $item) {
                if (($item['path'] ?? null) === $path && ! empty($item['name'])) {
                    return $item['name'];
                }
            }
        }

        return $record->attachment_original_name ?: ($record->tar_attachment_original_name ?? 'Supporting document.pdf');
    }

    private function trainingSnapshot(string $path)
    {
        foreach (\App\Models\PdsSnapshot::withTrashed()->cursor() as $snapshot) {
            foreach ([$snapshot->data, $snapshot->draft_data] as $data) {
                if (collect($data['relations']['pdsTrainings'] ?? [])->contains('attachment_path', $path)) return $snapshot;
            }
        }
        abort(404);
    }
}
