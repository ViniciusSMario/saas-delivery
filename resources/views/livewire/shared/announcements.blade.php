<div class="print:hidden">
    @if ($announcements->isNotEmpty())
        <div class="mb-6 space-y-2">
            @foreach ($announcements as $announcement)
                <div wire:key="announcement-{{ $announcement->id }}">
                    @include('partials.announcement-banner', ['announcement' => $announcement, 'dismiss' => $announcement->dismissible ? "dismiss({$announcement->id})" : null])
                </div>
            @endforeach
        </div>
    @endif
</div>
