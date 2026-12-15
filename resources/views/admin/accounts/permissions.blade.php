@extends('layouts.app')

@section('title', trans('account.action_assign_permissions'))
@section('icon', 'key')
@section('subtitle', $targetUser->nickname . '（' . $targetUser->account . '）')

@section('content')

    {{--
        權限設定頁（需求方 2026-12-16 重整）

        ⚠⚠ **卡片照「分區」分組，分區就是側邊欄的那 5 群。**
        重整前是 21 張卡平鋪在一個 row 裡 —— 管理者在「勾權限」與「用功能」
        兩個地方看到完全不同的組織方式，而那兩套分類沒有任何對應關係。

        ⚠ **分區標題在整個分區都被篩掉時不會出現**（Service 擋一層：整個分區
        沒有群組；這裡擋另一層：群組底下的 keyword 被操作者的權限篩光）——
        少了任何一層就會出現底下什麼都沒有的標題。

        ⚠ 第一個分區（首頁）的 `label` 是空字串，刻意不印標題 ——
        對齊側邊欄的「首頁」也在 5 群之上。

        詳見 .claude/knowledge/features/navigation-reorg.md
    --}}

    <div class="mb-3">
        <a href="{{ route('admin.accounts.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>{{ trans('account.action_back_to_list') }}
        </a>
    </div>

    <form id="form-permissions" data-save-url="{{ route('admin.accounts.ajax-assign-permissions', $targetUser->id) }}">
        @foreach($permissionMap as $section)
            @php
                /*
                 * 先把這個分區裡「真的有東西可勾」的群組算出來 ——
                 * 操作者只能指派自己有的權限（`$operatorKeywords`），
                 * 所以整個群組有可能一個都不剩。
                 */
                $visibleGroups = [];

                foreach ($section['groups'] as $group) {
                    $visibleKeywords = array_filter($group['keywords'], function ($item) use ($operatorKeywords) {
                        return blank($operatorKeywords) || in_array($item['keyword'], $operatorKeywords, true);
                    });

                    if (filled($visibleKeywords)) {
                        $visibleGroups[] = ['label' => $group['label'], 'keywords' => $visibleKeywords];
                    }
                }
            @endphp

            @if(filled($visibleGroups))
                @if(filled($section['label']))
                <h6 class="text-muted text-uppercase mt-4 mb-2" style="font-size:0.75rem;letter-spacing:0.05em">
                    {{ $section['label'] }}
                </h6>
                @endif

                <div class="row">
                @foreach($visibleGroups as $group)
                    <div class="col-md-4 mb-3">
                        <div class="main-card card h-100">
                            <div class="card-header py-2 d-flex justify-content-between align-items-center">
                                <strong style="font-size:0.875rem">{{ $group['label'] }}</strong>
                                <button type="button" class="btn btn-sm btn-outline-secondary js-toggle-all"
                                        data-label-all="{{ trans('account.perm_select_all') }}"
                                        data-label-none="{{ trans('account.perm_select_none') }}"
                                        style="font-size:0.75rem;padding:0.15rem 0.5rem">{{ trans('account.perm_select_all') }}</button>
                            </div>
                            <div class="card-body py-1">
                                @foreach($group['keywords'] as $item)
                                    <div class="form-check" style="margin-bottom:0.15rem">
                                        <input class="form-check-input" type="checkbox"
                                               name="permissions[]"
                                               value="{{ $item['keyword'] }}"
                                               id="perm-{{ $item['keyword'] }}"
                                               {{ in_array($item['keyword'], $currentKeywords, true) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="perm-{{ $item['keyword'] }}" style="font-size:0.8125rem">
                                            {{ $item['label'] }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
                </div>
            @endif
        @endforeach

        <div class="text-end mb-4">
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save me-1"></i>{{ trans('account.perm_save') }}
            </button>
        </div>
    </form>

    {{-- 訊息 Modal --}}
    <div class="modal fade" id="modal-perm-message" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-perm-message-text" class="mb-3"
                       data-msg-saved="{{ trans('account.perm_saved') }}"
                       data-msg-failed="{{ trans('account.perm_save_failed') }}"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
    <script src="{{ asset('js/account-permissions.js') }}?v={{ filemtime(public_path('js/account-permissions.js')) }}"></script>
@endsection
