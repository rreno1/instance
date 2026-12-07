<?php

namespace App\Http\Controllers\Commerce;

use App\Services\OrderMessages;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrderMessagingController
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(['before' => 'sometimes|integer|min:1']);
        $rows = $this->participants($request)
            ->whereNotNull('orders.last_message_id')
            ->when(isset($input['before']), fn (Builder $query) => $query->where('orders.last_message_id', '<', $input['before']))
            ->orderByDesc('orders.last_message_id')->limit(31)
            ->get(['orders.id as order_id', 'orders.shop_name', 'orders.last_message_id']);
        $page = $rows->take(30);
        $user = $request->user()->id;
        // Only do per-thread message work after limiting the participant's inbox page.
        $latest = DB::table('order_messages')->whereIn('id', $page->pluck('last_message_id'))
            ->get(['id', 'order_id', 'created_at'])->keyBy('id');
        $unread = DB::table('order_messages as messages')
            ->leftJoin('order_message_reads as reads', fn (JoinClause $join) => $join
                ->on('reads.order_id', '=', 'messages.order_id')->where('reads.user_id', '=', $user))
            ->whereIn('messages.order_id', $page->pluck('order_id'))
            ->where('messages.sender_id', '<>', $user)
            ->whereRaw('messages.id > coalesce(reads.last_message_id, 0)')
            ->groupBy('messages.order_id')->selectRaw('messages.order_id, count(*) as total')->pluck('total', 'order_id');
        $threads = $page->map(function ($thread) use ($latest, $unread): ?array {
            $message = $latest->get($thread->last_message_id);
            if (! $message || (int) $message->order_id !== (int) $thread->order_id) {
                return null;
            }

            return [
                'order_id' => (int) $thread->order_id, 'shop_name' => $thread->shop_name,
                'last_message_id' => (int) $thread->last_message_id, 'last_message_at' => $message->created_at,
                'unread_count' => (int) ($unread[$thread->order_id] ?? 0),
            ];
        })->filter()->values();

        return $this->json([
            'threads' => $threads,
            'next_before' => $rows->count() > 30 ? (int) $page->last()->last_message_id : null,
        ]);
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
            'unread_count' => $this->unread($order, $user),
            'next_before' => $messages->count() > 50 ? $page->first()->id : null,
            'can_send' => $participant->shop_status === 'approved' && $participant->status !== 'rejected',
        ]);
    }

    public function store(Request $request, int $order, OrderMessages $messages): JsonResponse
    {
        return DB::transaction(function () use ($request, $order, $messages): JsonResponse {
            $participant = $this->order($request, $order, true);
            abort_unless($participant->shop_status === 'approved' && $participant->status !== 'rejected', 409, 'This conversation is read only.');
            $input = $request->validate(['body' => 'required|string|max:2000']);
            $user = $request->user()->id;
            $row = $messages->append($order, $user, $input['body']);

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

            return $this->json(['unread_count' => $this->unread($order, $user)]);
        }, 3);
    }

    private function unread(int $order, int $user): int
    {
        $through = DB::table('order_message_reads')->where(['order_id' => $order, 'user_id' => $user])->value('last_message_id');

        return DB::table('order_messages')->where('order_id', $order)->where('id', '>', $through ?? 0)
            ->where('sender_id', '<>', $user)->count();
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
