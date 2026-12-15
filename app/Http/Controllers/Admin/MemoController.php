<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Memo\StoreMemoRequest;
use App\Http\Requests\Memo\UpdateMemoRequest;
use App\Http\Resources\MemoResource;
use App\Models\Memo;
use App\Services\MemoService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * 備忘錄控制器
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
class MemoController extends Controller
{
    private $memoService;

    public function __construct(MemoService $memoService)
    {
        $this->memoService = $memoService;
    }

    /**
     * 備忘錄頁面
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        return view('admin.memo.index', [
            // 被提醒人的候選：只有「收得到私訊」的人（見 MemoService 的註解）
            'candidates' => $this->memoService->recipientCandidates(),
            'canViewAll' => Auth::user()->hasPermission('memo.view_all'),

            /*
             * 首屏的備忘錄跟著頁面一起送出去（需求方 2026-12-15 回報
             * 「刷新的時候都會空白閃一下」）。
             *
             * ⚠ 空白的主因是**那一趟 ajax 往返**，不是後端慢 ——
             * 查詢本身只要十幾毫秒。資料跟著 HTML 一起到，前端直接畫就好。
             * （同 `TaskBoardController::index()` 的做法。）
             *
             * ⚠ 這一份是用**預設條件**產生的（沒有關鍵字），所以前端只在
             * 「沒有搜尋」時能用它 —— 否則會把搜尋結果蓋回全部。
             */
            'initial' => MemoResource::collection($this->memoService->mine(Auth::id())),
        ]);
    }

    /**
     * Ajax 我的備忘錄
     *
     * @param Request $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function ajaxMine(Request $request)
    {
        $params = $request->only(['keyword']);

        return MemoResource::collection(
            $this->memoService->mine(Auth::id(), Arr::get($params, 'keyword'))
        );
    }

    /**
     * Ajax 全部人的備忘錄
     *
     * ⚠⚠ **權限擋在這裡。** route 上的 `can:memo.view_all` 是第一道，
     * 但這一支會回傳**所有人的私人筆記** —— 多擋一次的成本是一個 if，
     * 漏掉的代價是全公司的備忘錄外洩。
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function ajaxAll(Request $request)
    {
        if (!Auth::user()->hasPermission('memo.view_all')) {
            return response()->json(['message' => trans('memo.msg.no_permission')], 403);
        }

        $params = $request->only(['user_id', 'keyword']);

        return MemoResource::collection(
            $this->memoService->all(Arr::get($params, 'user_id'), Arr::get($params, 'keyword'))
        );
    }

    /**
     * Ajax 新增
     *
     * @param StoreMemoRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxStore(StoreMemoRequest $request)
    {
        $params = $request->validated();

        try {
            $this->memoService->create(
                $params,
                $request->hasFile('images') ? $this->memoService->uploadImages($request->file('images')) : [],
                Auth::id()
            );

            return response()->json(['message' => trans('memo.msg.saved')]);
        } catch (\Exception $e) {
            Log::error('備忘錄新增失敗', ['error' => $e->getMessage(), 'user_id' => Auth::id()]);

            return response()->json(['message' => trans('memo.msg.save_failed')], 500);
        }
    }

    /**
     * Ajax 修改
     *
     * ⚠⚠ **只能改自己的。** 需求方 2026-12-15 指定管理者**只能看** ——
     * 而網址上只有一個 id，沒有這一關的話，有 `memo.view_all` 的人
     * 看到別人的備忘錄之後直接打這支就改得動。
     *
     * @param UpdateMemoRequest $request
     * @param Memo              $memo
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxUpdate(UpdateMemoRequest $request, Memo $memo)
    {
        if (!$this->isOwner($memo)) {
            return response()->json(['message' => trans('memo.msg.not_owner')], 403);
        }

        $params = $request->validated();

        try {
            $this->memoService->update(
                $memo,
                $params,
                $request->hasFile('images') ? $this->memoService->uploadImages($request->file('images')) : []
            );

            return response()->json(['message' => trans('memo.msg.saved')]);
        } catch (\Exception $e) {
            Log::error('備忘錄修改失敗', ['error' => $e->getMessage(), 'memo_id' => $memo->id]);

            return response()->json(['message' => trans('memo.msg.save_failed')], 500);
        }
    }

    /**
     * Ajax 刪除
     *
     * ⚠ 同 `ajaxUpdate()`：只能刪自己的。
     *
     * @param Memo $memo
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxDestroy(Memo $memo)
    {
        if (!$this->isOwner($memo)) {
            return response()->json(['message' => trans('memo.msg.not_owner')], 403);
        }

        try {
            $this->memoService->delete($memo);

            return response()->json(['message' => trans('memo.msg.deleted')]);
        } catch (\Exception $e) {
            Log::error('備忘錄刪除失敗', ['error' => $e->getMessage(), 'memo_id' => $memo->id]);

            return response()->json(['message' => trans('memo.msg.save_failed')], 500);
        }
    }

    /**
     * 這一則是我的嗎
     *
     * ⚠ **判準只有一份**：改與刪都問這一支。各寫一份遲早會分岔，
     * 而分岔的那一邊就是「別人改得動我的筆記」。
     *
     * @param Memo $memo
     * @return bool
     */
    private function isOwner(Memo $memo)
    {
        return (int) $memo->user_id === (int) Auth::id();
    }
}
