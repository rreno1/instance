<?php

namespace App\Http\Controllers\Commerce;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrderMessagingController
{
    public function index(Request $request): JsonResponse
    {
        $last = DB::table('order_messages')->whereColumn('order_id', 'orders.id')->latest('id');
        $threads = $this->participants($request)->whereExists(DB::table('order_messages')->whereColumn('order_id', 'orders.id'))
            ->select(['orders.id as order_id', 'orders.shop_name'])
            ->selectSub((clone $last)->select('created_at')->limit(1), 'last_message_at')
            ->selectSub((clone $last)->select('id')->limit(1), 'last_message_id')
            ->selectSub($this->unread($request->user()->id)->whereColumn('order_messages.order_id', 'orders.id')->selectRaw('count(*)'), 'unread_count')
            ->orderByDesc('last_message_id')->limit(100)->get();

        return $this->json(['threads' => $threads]);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        $participant = $this->order($request, $order);
        $input = $request->validate(['before' => 'sometimes|integer|min:1']);
        $messages = DB::table('order_messages')->where('order_id', $order)
            ->when(isset($input['before']), fn (Builder $query) => $query->where('id', '<', $input['before']))
            ->latest('id')->limit(51)->get();
        $page = $messages->take(50)->reverse()->values();
        $user = $request->user()->id;

        return $this->json([
            'messages' => $page->map(fn ($message) => $this->message($message, $user)),
            'unread_count' => $this->unread($user)->where('order_messages.order_id', $order)->count(),
            'next_before' => $messages->count() > 50 ? $page->first()->id : null,
            'can_send' => $participant->shop_status === 'approved' && $participant->status !== 'rejected',
        ]);
    }

    public function store(Request $request, int $order): JsonResponse
    {
        return DB::transaction(function () use ($request, $order): JsonResponse {
            $participant = $this->order($request, $order, true);
            abort_unless($participant->shop_status === 'approved' && $participant->status !== 'rejected', 409, 'This conversation is read only.');
            $input = $request->validate(['body' => 'required|string|max:2000']);
            $user = $request->user()->id;
            $row = ['order_id' => $order, 'sender_id' => $user, 'body' => $input['body'], 'created_at' => now()->toDateTimeString()];
            $row['id'] = DB::table('order_messages')->insertGetId($row);

            return $this->json(['message' => $this->message((object) $row, $user)], 201);
        }, 3);
    }

    public function read(Request $request, int $order): JsonResponse
    {
        return DB::transaction(function () use ($request, $order): JsonResponse {
            $this->order($request, $order, true);
            $input = $request->validate(['through_id' => 'required|integer|min:1']);
            $user = $request->user()->id;
            $last = DB::table('order_messages')->where('order_id', $order)->where('id', '<=', $input['through_id'])->max('id');
            $read = DB::table('order_message_reads')->where(['order_id' => $order, 'user_id' => $user])->value('last_message_id');
            if ($last !== null && (int) $last > (int) $read) {
                DB::table('order_message_reads')->updateOrInsert(['order_id' => $order, 'user_id' => $user], ['last_message_id' => $last]);
            }

            return $this->json(['unread_count' => $this->unread($user)->where('order_messages.order_id', $order)->count()]);
        }, 3);
    }

    private function unread(int $user): Builder
    {
        return DB::table('order_messages')->where('sender_id', '<>', $user)
            ->whereRaw('order_messages.id > coalesce((select last_message_id from order_message_reads where order_id = order_messages.order_id and user_id = ?), 0)', [$user]);
    }

    private function participants(Request $request): Builder
    {
        $user = $request->user();
        abort_if($user->is_admin || ! in_array($user->role, ['customer', 'store'], true), 403);

        return DB::table('orders')->join('shops', 'shops.id', '=', 'orders.shop_id')
            ->whereColumn('orders.buyer_id', '<>', 'shops.owner_id')
            ->where($user->role === 'store' ? 'shops.owner_id' : 'orders.buyer_id', $user->id);
    }

    private function order(Request $request, int $id, bool $lock = false): object
    {
        $row = $this->participants($request)->where('orders.id', $id)->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->first(['orders.status', 'shops.status as shop_status']);
        abort_unless($row, 404);

        return $row;
    }

    private function message(object $message, int $user): array
    {
        return ['id' => (int) $message->id, 'body' => $message->body, 'mine' => (int) $message->sender_id === $user, 'is_notice' => (bool) ($message->is_notice ?? false), 'created_at' => $message->created_at];
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'private, no-store');
    }
}
