<?php

namespace App\Http\Requests;

use App\Models\BcEvent;
use Gate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveBcEventRequest extends FormRequest
{
    public function authorize()
    {
        return Gate::allows($this->route('bc_event') ? 'bc_event_edit' : 'bc_event_create');
    }

    public function rules()
    {
        $rules = [
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'prizes' => ['required', 'array', 'min:1', 'max:50'],
            'prizes.*.count' => ['required', 'integer', 'min:1', 'max:1000'],
            'prizes.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000000'],
        ];

        if (! $this->route('bc_event') && $this->boolean('add_users')) {
            $rules['extra_usernames'] = ['required', 'array', 'list', 'size:3'];
            $rules['extra_usernames.*'] = ['required', 'string', 'distinct'];
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'starts_on.required' => 'Başlangıç tarihini seç.',
            'ends_on.required' => 'Bitiş tarihini seç.',
            'ends_on.after_or_equal' => 'Bitiş tarihi başlangıçtan önce olamaz.',
            'extra_usernames.*' => 'Üç farklı kullanıcı adı gir.',
            'prizes.required' => 'En az bir ödül satırı olmalı.',
            'prizes.*.count.*' => 'Kazanan sayısı 1 ile 1000 arasında tam sayı olmalı.',
            'prizes.*.amount.*' => 'Kişi başı ödül 0 veya daha büyük, en fazla iki ondalıklı bir tutar olmalı.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->checkDates($validator, $this->route('bc_event'));

            if (array_sum(array_column($this->input('prizes'), 'count')) > 1000) {
                $validator->errors()->add('prizes', 'Toplam kazanan sayısı 1000\'i geçemez.');
            }
        }];
    }

    /**
     * Başlamış etkinliğin geçmiş günleri değiştirilemez, yoksa toplanmış çevrimler yeni aralığa uymaz.
     */
    private function checkDates(Validator $validator, ?BcEvent $event): void
    {
        [$from, $to] = [$this->input('starts_on'), $this->input('ends_on')];
        $status = $event?->status();

        if ($status === 'past') {
            if ($from !== $event->starts_on || $to !== $event->ends_on) {
                $validator->errors()->add('starts_on', 'Biten etkinliğin tarihleri değiştirilemez.');
            }

            return;
        }

        if ($status === 'active' && $from !== $event->starts_on) {
            $validator->errors()->add('starts_on', 'Başlamış etkinliğin başlangıç tarihi değiştirilemez.');
        }

        if ($to < BcEvent::today()->toDateString()) {
            $validator->errors()->add('ends_on', 'Bitiş tarihi bugünden önce olamaz.');
        }

        $other = BcEvent::where('starts_on', '<=', $to)->where('ends_on', '>=', $from)
            ->when($event, fn ($query) => $query->whereKeyNot($event->id))
            ->first();

        if ($other) {
            $validator->errors()->add('starts_on', 'Bu tarihler '.$other->period().' etkinliğiyle çakışıyor.');
        }
    }

    /** @return array{starts_on: string, ends_on: string, prizes: array<int, array{count: int, amount: float}>, extra_usernames?: list<string>} */
    public function eventData(): array
    {
        return [
            'starts_on' => $this->input('starts_on'),
            'ends_on' => $this->input('ends_on'),
            'prizes' => array_map(fn (array $prize): array => [
                'count' => (int) $prize['count'],
                'amount' => (float) $prize['amount'],
            ], array_values($this->input('prizes'))),
        ] + $this->safe()->only('extra_usernames');
    }
}
