@extends('layouts.admin')
@section('content')
<div class="card">
    <div class="card-header">
        {{ trans('cruds.bcTurnover.title') }}
    </div>

    <div class="card-body">
        <form class="form-inline mb-3" method="GET" action="{{ route('admin.bc-turnovers.index') }}">
            <label class="mr-2" for="event">Etkinlik</label>
            <select class="form-control" name="event" id="event" onchange="this.form.submit()">
                @foreach($events as $option)
                    <option value="{{ $option->id }}" {{ $event && $event->id === $option->id ? 'selected' : '' }}>{{ $option->period() }}</option>
                @endforeach
            </select>
        </form>

        <ul class="nav nav-tabs mb-3" role="tablist">
            @foreach($tabs as $key => $tab)
                <li class="nav-item">
                    <a class="nav-link {{ $loop->first ? 'active' : '' }}" id="tab-{{ $key }}" data-toggle="tab" href="#pane-{{ $key }}" role="tab" aria-controls="pane-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                        {{ trans('cruds.bcTurnover.tabs.' . $key) }} ({{ $tab['rows']->count() }})
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="tab-content border-0">
            @foreach($tabs as $key => $tab)
                <div class="tab-pane {{ $loop->first ? 'active' : '' }}" id="pane-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}">
                    <table class="table table-bordered table-striped table-hover datatable" style="width: 100%" data-order-column="{{ 2 + count($tab['amounts']) }}">
                        <thead>
                            <tr>
                                <th>{{ trans('cruds.bcTurnover.fields.player_id') }}</th>
                                <th>{{ trans('cruds.bcTurnover.fields.name') }}</th>
                                <th>{{ trans('cruds.bcTurnover.fields.username') }}</th>
                                @foreach($tab['amounts'] as $amount)
                                    <th>{{ trans('cruds.bcTurnover.fields.' . $amount) }}</th>
                                @endforeach
                                <th>{{ trans('cruds.bcTurnover.fields.updated_at') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($tab['rows'] as $item)
                                <tr>
                                    <td>{{ $item->player_id }}</td>
                                    <td>{{ $item->name }}</td>
                                    <td>{{ $item->username }}</td>
                                    @foreach($tab['amounts'] as $amount)
                                        <td class="text-right" data-order="{{ $item->$amount }}">{{ number_format((float) $item->$amount, 2) }}</td>
                                    @endforeach
                                    <td>{{ $item->updated_at }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
@section('scripts')
@parent
<script>
    $(function () {
        // Satır seçimi ve toplu işlem yok: ortak tablonun ilk sütun ayarları kapatılır.
        $.fn.dataTable.defaults.columnDefs = []

        // Gizli sekmede sütun genişlikleri ölçülemez, bu yüzden tablo sekme ilk açıldığında kurulur.
        function initTable(pane) {
            let table = $(pane).find('table[data-order-column]')
            if (!table.length || $.fn.dataTable.isDataTable(table)) return
            table.DataTable({
                select: false,
                order: [[Number(table.data('order-column')), 'desc']],
                buttons: $.fn.dataTable.defaults.buttons.filter(b => !['selectAll', 'selectNone'].includes(b.extend))
            })
        }

        // Sekmeyi CoreUI değiştirir ve kendi olay adını kullanır; Bootstrap'ınki de dinlenir.
        $('a[data-toggle="tab"]').on('shown.coreui.tab shown.bs.tab', e => initTable($(e.target).attr('href')))
        initTable('.tab-pane.active')
    })
</script>
@endsection
