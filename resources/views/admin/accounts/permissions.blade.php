@extends('layouts.app')

@section('title', trans('account.action_assign_permissions'))
@section('icon', 'key')
@section('subtitle', $targetUser->nickname . '（' . $targetUser->account . '）')

@section('content')

    {{--
        權限設定頁（需求方 2026-12-16 重整）

        ⚠⚠ **權限列照「分區」分組，分區就是側邊欄的那 5 群。**
        重整前是 21 張卡平鋪在一個 row 裡 —— 管理者在「勾權限」與「用功能」
        兩個地方看到完全不同的組織方式，而那兩套分類沒有任何對應關係。

        ⚠ **分區標題在整個分區都被篩掉時不會出現**（Service 擋一層：整個分區
        沒有群組；這裡擋另一層：群組底下的 keyword 被操作者的權限篩光）——
        少了任何一層就會出現底下什麼都沒有的標題。

        ⚠ 第一個分區（首頁）的 `label` 是空字串，刻意不印標題 ——
        對齊側邊欄的「首頁」也在 5 群之上。

        詳見 .claude/knowledge/features/navigation-reorg.md
    --}}

    <link rel="stylesheet" href="{{ asset('css/account-permissions.css') }}?v={{ filemtime(public_path('css/account-permissions.css')) }}">

    <form id="form-permissions" data-save-url="{{ route('admin.accounts.ajax-assign-permissions', $targetUser->id) }}">
        <div class="permission-tools">
            <a href="{{ route('admin.accounts.index') }}" class="permission-back">
                <i class="fas fa-arrow-left me-1"></i>{{ trans('account.action_back_to_list') }}
            </a>
            <span class="permission-total" aria-live="polite"><i class="fas fa-check-square"></i> <span></span></span>
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="fas fa-save me-1"></i>{{ trans('account.perm_save') }}
            </button>
        </div>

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
                <section class="permission-section">
                    @if(filled($section['label']))
                        <h2 class="permission-section-title">{{ $section['label'] }}</h2>
                    @endif

                    <div class="permission-list">
                        @foreach($visibleGroups as $group)
                            <div class="permission-group" role="group"
                                 aria-labelledby="permission-name-{{ $loop->parent->index }}-{{ $loop->index }}">
                                <div class="permission-heading">
                                    <h3 id="permission-name-{{ $loop->parent->index }}-{{ $loop->index }}">{{ $group['label'] }}</h3>
                                    @if(count($group['keywords']) > 1)
                                        <span class="permission-count"></span>
                                        <button type="button" class="permission-toggle js-toggle-all"
                                                data-label-all="{{ trans('account.perm_select_all') }}"
                                                data-label-none="{{ trans('account.perm_select_none') }}">
                                            {{ trans('account.perm_select_all') }}
                                        </button>
                                    @endif
                                </div>
                                <div class="permission-options">
                                    @foreach($group['keywords'] as $item)
                                        <label class="permission-option" for="perm-{{ $item['keyword'] }}">
                                            <input class="form-check-input" type="checkbox" name="permissions[]"
                                                   value="{{ $item['keyword'] }}" id="perm-{{ $item['keyword'] }}"
                                                   {{ in_array($item['keyword'], $currentKeywords, true) ? 'checked' : '' }}>
                                            <span>{{ $item['label'] }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        <div class="permission-footer">
            <button type="submit" class="btn btn-primary btn-sm">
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
