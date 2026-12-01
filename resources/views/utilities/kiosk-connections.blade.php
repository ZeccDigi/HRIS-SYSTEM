<div class="space-y-4 rounded-xl border border-slate-200 bg-white p-4">
 <div class="flex flex-wrap items-center justify-between gap-3">
  <div>
   <h1 class="text-2xl font-bold">Kiosk Connections</h1>
   <p class="text-sm text-slate-600">Connect an attendance computer to this HRIS. Create one key per computer and paste it into the kiosk's Settings.</p>
  </div>
  <div class="flex flex-wrap items-center gap-2">
   <form method="POST" action="{{ route('kiosk-devices.sync-all') }}">
    @csrf
    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-emerald-700 transition">
     <i class="fa-solid fa-rotate"></i>
     <span>Sync All Kiosks</span>
    </button>
   </form>
  </div>
 </div>

 @if(session('kiosk_key'))
 <div class="rounded-lg border border-amber-300 bg-amber-50 p-4"><p class="font-bold">Copy this key now. It is shown once.</p><input readonly aria-label="New kiosk key" class="mt-2 w-full font-mono text-sm" value="{{ session('kiosk_key') }}" onclick="this.select()"><p class="mt-2 text-sm">Keep the key private. It permits employee sync, attendance upload and locator scanning.</p></div>
 @endif

 <form method="POST" action="{{ route('kiosk-devices.store') }}" class="flex w-full items-center gap-3">@csrf<input name="name" required maxlength="100" placeholder="Computer name, e.g. Entrance kiosk" class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm"><button class="shrink-0 rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 transition">Create kiosk key</button></form>
 @error('name')<p class="text-red-700">{{ $message }}</p>@enderror

 <table class="w-full text-sm">
  <thead>
   <tr class="text-left border-b border-slate-200 text-xs uppercase text-slate-500">
    <th class="p-3">Computer</th>
    <th>Last connected</th>
    <th>Status</th>
    <th class="p-3 text-right">Actions</th>
   </tr>
  </thead>
  <tbody>
  @foreach($devices as $device)
   <tr class="border-t">
    <td class="p-3 font-medium text-slate-800">{{ $device->name }}</td>
    <td class="text-slate-600">{{ $device->last_seen_at ?? 'Not connected yet' }}</td>
    <td>
     @if($device->revoked_at)
      <span class="inline-flex items-center rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-bold text-rose-700">Revoked</span>
     @elseif(!empty($device->sync_requested_at))
      <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-bold text-amber-700">Sync queued</span>
     @else
      <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-bold text-emerald-700">Active</span>
     @endif
    </td>
    <td class="p-3">
     @php($isRevoked = (bool) $device->revoked_at)
     <div class="flex items-center justify-end gap-3">
      <form method="POST" action="{{ route('kiosk-devices.sync', $device->id) }}">
       @csrf
       <button type="submit" @disabled($isRevoked) class="inline-flex items-center gap-1 rounded-md border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-bold text-[#0038a8] transition {{ $isRevoked ? 'cursor-not-allowed opacity-40' : 'hover:bg-blue-100' }}">
        <i class="fa-solid fa-rotate"></i> Sync
       </button>
      </form>
      <form method="POST" action="{{ route('kiosk-devices.revoke', $device->id) }}">
       @csrf
       <button type="submit" @disabled($isRevoked) class="text-xs font-semibold text-red-700 {{ $isRevoked ? 'cursor-not-allowed opacity-40' : 'hover:underline' }}">Revoke access</button>
      </form>
      <form method="POST" action="{{ route('kiosk-devices.destroy', $device->id) }}" onsubmit="return confirm('Archive this kiosk device?')">
       @csrf
       @method('DELETE')
       <button type="submit" title="Archive" aria-label="Archive kiosk device" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-red-600 transition hover:bg-red-50">
        <i class="fa-solid fa-box-archive text-sm" aria-hidden="true"></i>
       </button>
      </form>
     </div>
    </td>
   </tr>
  @endforeach
  </tbody>
 </table>
 {{ $devices->links() }}
</div>
