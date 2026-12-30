@extends('layouts.admin')
@section('styles')
<style>.ck-editor__editable { min-height: 360px; }</style>
@endsection
@section('content')
<div class="card">
    <div class="card-header">Promosyon kuralları ve açıklamalar: {{ $event->period() }}</div>

    <div class="card-body">
        <form method="POST" action="{{ route('admin.bc-events.rules.update', $event) }}">
            @method('PUT')
            @csrf
            <div class="form-group">
                <textarea class="form-control" name="rules" id="rules" rows="16">{{ old('rules', $event->rulesTemplate()) }}</textarea>
                <small class="form-text text-muted">Site adı için <code>[site_adi]</code>, yarışma başlığı için <code>[yarisma_adi]</code> kullanabilirsin. Bu alanlar yayında otomatik doldurulur.</small>
                <span class="help-block">Bu metin yalnızca bu etkinliğin herkese açık sayfasında görünür. Boş bırakılırsa kurallar kutusu gizlenir.</span>
            </div>
            <div class="form-group">
                <button class="btn btn-danger" type="submit">Kaydet</button>
            </div>
        </form>
    </div>
</div>
@endsection
@section('scripts')
@parent
<script>
    // Yalnızca sunucunun kabul ettiği biçimler: BcEvent::setRulesAttribute ile aynı tutulmalı.
    ClassicEditor.create(document.getElementById('rules'), {
        toolbar: ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo'],
        heading: {
            options: [
                { model: 'paragraph', title: 'Paragraf', class: 'ck-heading_paragraph' },
                { model: 'heading3', view: 'h3', title: 'Başlık', class: 'ck-heading_heading3' },
                { model: 'heading4', view: 'h4', title: 'Alt başlık', class: 'ck-heading_heading4' }
            ]
        }
    }).catch(console.error)
</script>
@endsection
