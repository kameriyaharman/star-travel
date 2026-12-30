<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsappAccount;
use Illuminate\Support\Facades\Http;

class WhatsappService
{
    /** Send through the WhatsApp Cloud API. Returns the fields to store on the message. */
    public function send(Conversation $c, Message $m): array
    {
        if (! $m->body) {
            abort(422, 'Attachments can be sent from WhatsApp directly. Add a text message here.');
        }
        $res = Http::withToken($c->account->token)->timeout(15)
            ->post('https://graph.facebook.com/'.config('services.meta.version')."/{$c->account->phone_number_id}/messages", [
                'messaging_product' => 'whatsapp', 'to' => '91'.$c->customer->phone, 'type' => 'text', 'text' => ['body' => $m->body],
            ]);
        abort_if($res->failed(), 422, 'WhatsApp did not accept the message: '.($res->json('error.message') ?? 'unknown error'));

        return ['status' => 'sent', 'wa_id' => $res->json('messages.0.id')];
    }

    public function receive(string $phone, ?string $name, ?string $body, array $o = []): Conversation
    {
        if (! empty($o['wa_id']) && $seen = Message::where('wa_id', $o['wa_id'])->first()) {
            return $seen->conversation;
        }
        $account = $o['account'] ?? null;
        $brand = $account?->brand_id ?? $o['brand_id'] ?? null;
        $phone = \App\Support\Settings::phone($phone);
        $c = Conversation::whereHas('customer', fn ($q) => $q->where('phone', $phone))->where('brand_id', $brand)->with('trip')->first();
        if (! $c || ! $c->trip || in_array($c->trip->stage, ['past', 'dropped', 'cancelled'])) {
            // Same intake as every other source, so duplicate check and round robin apply here too.
            $trip = app(LeadService::class)->intake(['name' => $name ?: $phone, 'phone' => $phone, 'brand_id' => $brand, 'source' => 'WhatsApp', 'channel' => 'whatsapp', 'requirement' => $body], false, $o['assign_to'] ?? $account?->user_id)['trip'];
            $c = Conversation::updateOrCreate(['customer_id' => $trip->customer_id, 'brand_id' => $brand], ['trip_id' => $trip->id, 'user_id' => $trip->user_id, 'whatsapp_account_id' => $account?->id ?? WhatsappAccount::where('brand_id', $brand)->value('id')]);
        }
        $c->messages()->create(['direction' => 'in', 'body' => $body, 'wa_id' => $o['wa_id'] ?? null]);
        $c->update(['last_message_at' => now(), 'unread' => $c->unread + 1, 'user_id' => $c->user_id ?? $c->trip?->user_id]);

        return $c;
    }
}
