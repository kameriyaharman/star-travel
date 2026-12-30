<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Trip;
use App\Models\WhatsappAccount;
use App\Services\WhatsappService;
use App\Support\Settings;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    private function visible(Request $r)
    {
        return Conversation::when($r->user()->ownTripsOnly(), fn ($q) => $q->where('user_id', $r->user()->id));
    }

    public function index(Request $r)
    {
        $like = $this->search($r->q);
        $q = $this->visible($r)->with('customer:id,name,phone', 'brand:id,name,color', 'user:id,name', 'trip:id,code,stage,destination')
            ->addSelect(['last_text' => \App\Models\Message::select('body')->whereColumn('conversation_id', 'conversations.id')->where('direction', '!=', 'note')->latest('id')->limit(1)])
            ->when($r->filled('brand_id'), fn ($q) => $q->where('brand_id', $r->brand_id))->when($r->filled('user_id'), fn ($q) => $r->user_id === 'none' ? $q->whereNull('user_id') : $q->where('user_id', $r->user_id))
            ->when($r->boolean('unread'), fn ($q) => $q->where('unread', '>', 0))->when($like, fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));

        return $q->latest('last_message_at')->limit(200)->get();
    }

    public function show(Request $r, int $id)
    {
        $c = $this->visible($r)->with('customer', 'brand:id,name,color', 'user:id,name', 'trip.user:id,name', 'account')->findOrFail($id);
        $c->unread && $c->update(['unread' => 0]);

        return ['conversation' => $c, 'messages' => $c->messages()->with('user:id,name')->latest('id')->limit(200)->get()->reverse()->values(), 'live' => $c->account?->status === 'connected',
            'next_task' => $c->trip?->tasks()->whereNull('done_at')->orderBy('due_at')->first()];
    }

    /** Open (or create) the thread for a trip's guest. */
    public function start(Request $r)
    {
        $d = $r->validate(['trip_id' => 'required|exists:trips,id']);
        $t = $this->guardTrip(Trip::find($d['trip_id']));

        return Conversation::firstOrCreate(['customer_id' => $t->customer_id, 'brand_id' => $t->brand_id], [
            'trip_id' => $t->id, 'user_id' => $t->user_id, 'last_message_at' => now(), 'whatsapp_account_id' => WhatsappAccount::where('brand_id', $t->brand_id)->value('id')]);
    }

    public function send(Request $r, int $id, WhatsappService $wa)
    {
        $c = $this->visible($r)->with('customer', 'account')->findOrFail($id);
        $d = $r->validate(['body' => 'required_without:file|nullable|string|max:4000', 'kind' => 'required|in:out,note,in', 'file' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192']);
        $m = $c->messages()->make(['direction' => $d['kind'], 'body' => $d['body'] ?? null, 'user_id' => $r->user()->id, 'attachment' => $this->keep($r->file('file'), 'chat'), 'status' => $d['kind'] === 'out' ? 'logged' : null]);
        $link = null;
        if ($d['kind'] === 'out') {
            if ($c->account?->status === 'connected') {
                $m->fill($wa->send($c, $m));
            } else {
                // Number not on the Cloud API yet: open WhatsApp with the text ready and keep the record here.
                $link = 'https://wa.me/91'.$c->customer->phone.'?text='.rawurlencode($d['body'] ?? '');
            }
        }
        $m->save();
        if ($d['kind'] !== 'note') {
            $c->update(['last_message_at' => now()]);
            if ($c->trip && $d['kind'] === 'out') {
                $c->trip->update(['contacted_at' => $c->trip->contacted_at ?? now(), 'stage' => $c->trip->stage === 'new' ? 'in_progress' : $c->trip->stage]);
            }
        }

        return ['message' => $m, 'link' => $link];
    }

    /** For numbers that cannot be integrated: log an incoming chat by hand. */
    public function manual(Request $r, WhatsappService $wa)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'phone' => 'required|string|max:20|regex:/\d{6,}/', 'brand_id' => 'nullable|exists:brands,id', 'body' => 'required|string|max:4000']);

        return $wa->receive($d['phone'], $d['name'], $d['body'], ['brand_id' => $d['brand_id'] ?? null, 'assign_to' => $r->user()->takes_leads ? $r->user()->id : null]);
    }

    public function assign(Request $r, int $id)
    {
        abort_unless($r->user()->allowed('assign'), 403);
        Conversation::findOrFail($id)->update($r->validate(['user_id' => 'required|exists:users,id']));

        return ['ok' => true];
    }
}
