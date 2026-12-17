{{-- 排班視窗會由 Bootstrap 移至 body，主題與排版掛在視窗本身。 --}}
<div class="modal fade sc-modal" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <span class="sc-emblem" aria-hidden="true"><i class="fas fa-{{ $icon }}"></i></span>
                <h2 class="modal-title" id="{{ $id }}-title">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ trans('shift.close') }}"></button>
            </div>
            <div class="modal-body">
                {{ $slot }}
            </div>
        </div>
    </div>
</div>
