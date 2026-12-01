<?php

namespace App\Notifications;

use App\Models\CoreTimeRequest;
use Illuminate\Notifications\Notification;

class CoreTimeRequestNotification extends Notification
{
    public function __construct(public CoreTimeRequest $request, public string $action) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $pending = in_array($this->action, ['submitted', 'updated'], true);
        return [
            'type' => 'core_time_request', 'core_time_request_id' => $this->request->id,
            'title' => 'Core Time', 'message' => 'Core-time request #'.$this->request->id.' '.$this->action.'.',
            'action_url' => $pending ? route('hr.core-time.show', $this->request) : route('core-time.show', $this->request),
        ];
    }
}
