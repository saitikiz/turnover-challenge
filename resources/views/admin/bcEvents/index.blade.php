@extends('layouts.admin')
@section('content')
@can('bc_event_create')
    <div style="margin-bottom: 10px;" class="row">
        <div class="col-lg-12">
            <a class="btn btn-success" href="{{ route('admin.bc-events.create') }}">Yeni etkinlik</a>
        </div>
    </div>
@endcan
<div class="card">
    <div class="card-header">Etkinlikler</div>

    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover">
                <thead>
                    <tr>
                        <th>Tarih</th>
                        <th>Durum</th>
                        <th class="text-right">Kazanan</th>
                        <th class="text-right">Ödül havuzu</th>
                        <th>&nbsp;</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($events as $event)
                        <tr>
                            <td>{{ $event->period() }}</td>
                            <td>
                                @switch($event->status())
                                    @case('active') <span class="badge badge-success">Sürüyor</span> @break
                                    @case('upcoming') <span class="badge badge-info">Başlamadı</span> @break
                                    @default <span class="badge badge-secondary">Bitti</span>
                                @endswitch
                            </td>
                            <td class="text-right">{{ $event->winnerCount() }}</td>
                            <td class="text-right">{{ number_format($event->prizePool(), 2, ',', '.') . ' ₺' }}</td>
                            <td>
                                @canany(['bc_total_turnover_access', 'bc_casino_turnover_access', 'bc_sport_turnover_access'])
                                    <a class="btn btn-xs btn-primary" href="{{ route('admin.bc-turnovers.index', ['event' => $event->id]) }}">Çevrimler</a>
                                @endcanany
                                @can('bc_event_edit')
                                    <a class="btn btn-xs btn-info" href="{{ route('admin.bc-events.edit', $event) }}">Düzenle</a>
                                    <a class="btn btn-xs btn-info" href="{{ route('admin.bc-events.rules', $event) }}">Kurallar</a>
                                @endcan
                                @can('bc_event_delete')
                                    <form action="{{ route('admin.bc-events.destroy', $event) }}" method="POST" onsubmit="return confirm('{{ $event->period() }} etkinliği silinsin mi? Sıralaması da yayından kalkar.');" style="display: inline-block;">
                                        @method('DELETE')
                                        @csrf
                                        <input type="submit" class="btn btn-xs btn-danger" value="Sil">
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Henüz etkinlik yok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
