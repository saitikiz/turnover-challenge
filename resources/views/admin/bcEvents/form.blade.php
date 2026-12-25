@extends('layouts.admin')
@section('content')
@php
    $status = $event->exists ? $event->status() : 'upcoming';
@endphp
<div class="card">
    <div class="card-header">{{ $event->exists ? $event->period() . ' etkinliğini düzenle' : 'Yeni etkinlik' }}</div>

    <div class="card-body">
        <form method="POST" action="{{ $event->exists ? route('admin.bc-events.update', $event) : route('admin.bc-events.store') }}">
            @if($event->exists) @method('PUT') @endif
            @csrf
            <div class="form-row">
                <div class="form-group col-md-3">
                    <label class="required" for="starts_on">Başlangıç tarihi</label>
                    <input class="form-control {{ $errors->has('starts_on') ? 'is-invalid' : '' }}" type="date" name="starts_on" id="starts_on" value="{{ old('starts_on', $event->starts_on) }}" @if($status !== 'upcoming') readonly @endif required>
                    <span class="help-block">Seçilen gün 00:00'da başlar.</span>
                </div>
                <div class="form-group col-md-3">
                    <label class="required" for="ends_on">Bitiş tarihi</label>
                    <input class="form-control {{ $errors->has('ends_on') ? 'is-invalid' : '' }}" type="date" name="ends_on" id="ends_on" value="{{ old('ends_on', $event->ends_on) }}" @if($status === 'past') readonly @else min="{{ \App\Models\BcEvent::today()->toDateString() }}" @endif required>
                    <span class="help-block">Seçilen gün 23:59:59'da biter.</span>
                </div>
            </div>

            @unless($event->exists)
                <div class="form-group form-check">
                    <input class="form-check-input" type="checkbox" name="add_users" id="add_users" value="1" @checked(old('add_users'))>
                    <label class="form-check-label" for="add_users">Kullanıcı tanımla</label>
                </div>
                <fieldset id="extra-users" @if(!old('add_users')) hidden disabled @endif>
                    <div class="form-row">
                        @for($i = 0; $i < 3; $i++)
                            <div class="form-group col-md-3">
                                <label class="required" for="username-{{ $i }}">{{ $i + 1 }}. kullanıcı adı</label>
                                <input class="form-control" type="text" id="username-{{ $i }}" name="extra_usernames[]" value="{{ old('extra_usernames.'.$i) }}" required>
                            </div>
                        @endfor
                    </div>
                </fieldset>
            @endunless

            <div class="form-group">
                <label class="required">Ödül dağılımı</label>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm" id="prizes" style="max-width: 760px">
                        <thead>
                            <tr>
                                <th style="width: 100px">Sıra</th>
                                <th>Kazanan</th>
                                <th>Kişi başı (₺)</th>
                                <th class="text-right">Toplam</th>
                                <th style="width: 50px"></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                        <tfoot>
                            <tr>
                                <th>Toplam</th>
                                <th id="prize-winners"></th>
                                <th class="text-right">Ödül havuzu</th>
                                <th class="text-right" id="prize-pool"></th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <button class="btn btn-secondary btn-sm" type="button" id="add-prize">Satır ekle</button>
                <span class="help-block">Ödül verilmeyecek sıralar için kişi başı tutara 0 yaz.</span>
            </div>

            <div class="form-group">
                <button class="btn btn-danger" type="submit">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<template id="prize-row">
    <tr>
        <td class="align-middle" data-rank></td>
        <td><input class="form-control form-control-sm" data-field="count" type="number" min="1" max="1000" step="1" aria-label="Kazanan" required></td>
        <td><input class="form-control form-control-sm" data-field="amount" type="number" min="0" step="0.01" aria-label="Kişi başı ödül" required></td>
        <td class="align-middle text-right" data-total></td>
        <td class="text-center"><button class="btn btn-sm btn-link text-danger" type="button" data-remove aria-label="Satırı sil">&times;</button></td>
    </tr>
</template>
@endsection
@section('scripts')
@parent
<script>
    $(function () {
        $('#add_users').on('change', function () {
            $('#extra-users').prop({ hidden: !this.checked, disabled: !this.checked })
        })

        const body = document.querySelector('#prizes tbody')
        const template = document.getElementById('prize-row')
        const money = value => value.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺'
        let nextIndex = 0

        function addRow(prize) {
            const row = template.content.firstElementChild.cloneNode(true)
            row.querySelectorAll('[data-field]').forEach(input => {
                input.name = `prizes[${nextIndex}][${input.dataset.field}]`
                input.value = prize[input.dataset.field] ?? ''
            })
            nextIndex++
            body.append(row)
        }

        // Sıra aralıkları kazanan sayılarından hesaplanır, böylece boşluk veya çakışma olamaz.
        function refresh() {
            let last = 0, winners = 0, pool = 0
            for (const row of body.rows) {
                const count = Math.max(0, parseInt(row.querySelector('[data-field=count]').value) || 0)
                const amount = Math.max(0, parseFloat(row.querySelector('[data-field=amount]').value) || 0)
                row.querySelector('[data-rank]').textContent = count ? (count === 1 ? last + 1 : `${last + 1} – ${last + count}`) : '-'
                row.querySelector('[data-total]').textContent = money(count * amount)
                last += count
                winners += amount > 0 ? count : 0
                pool += count * amount
            }
            document.getElementById('prize-winners').textContent = winners + ' kişi'
            document.getElementById('prize-pool').textContent = money(pool)
        }

        @json(array_values((array) old('prizes', $event->prizes))).forEach(addRow)
        refresh()

        body.addEventListener('input', refresh)
        body.addEventListener('click', event => {
            const button = event.target.closest('[data-remove]')
            if (button && body.rows.length > 1) {
                button.closest('tr').remove()
                refresh()
            }
        })
        document.getElementById('add-prize').addEventListener('click', () => {
            addRow({ count: 1, amount: '' })
            refresh()
        })
    })
</script>
@endsection
