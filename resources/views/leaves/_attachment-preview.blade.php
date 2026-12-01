@foreach($leaveRequest->allAttachments() as $attachment)
    <x-supporting-document :path="$attachment['path']" :original-name="$attachment['name']" />
@endforeach
