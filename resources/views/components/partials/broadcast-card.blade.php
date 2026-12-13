<template x-if="{{ $record }}.announcement">
    <div class="broadcast-card">
        <div class="notification-metadata broadcast-metadata">
            <span x-text="{{ $record }}.announcement.sender || ({{ $record }}.announcement.senderRole === 0 ? 'Super Admin' : 'Admin')"></span>
            <span x-text="{{ $record }}.announcement.department"></span>
            <span class="attention-pill broadcast-priority"><span class="broadcast-dot" :data-priority="{{ $record }}.announcement.priority" aria-hidden="true"></span><span x-text="{{ $record }}.announcement.priority + ' priority'"></span></span>
        </div>
        @include('components.partials.broadcast-details', ['expression' => $record.'.announcement.details'])
    </div>
</template>
