@extends('layouts.app')
@section('title', 'Единицы учета')
@section('content')
<div class="head">
    <h1>Единицы учета</h1>
</div>
<p class="muted small">Все оборудование и мебель plan, в том числе заведенное из 1С. Нерасставленные ставят на
план со страницы этажа ("Поставить на план"), место меняется только там и актом передачи.</p>

<form method="get" class="filters">
    <input name="q" value="{{ $search }}" placeholder="Название, инв. или заводской номер">
    <select name="office_id">
        <option value="">Все филиалы</option>
        @foreach($offices as $o)<option value="{{ $o->id }}" @selected($officeId === $o->id)>{{ $o->display_name }}</option>@endforeach
    </select>
    <select name="category_id">
        <option value="">Все категории</option>
        @foreach($categories->groupBy(fn ($c) => $c->layer->name) as $layer => $cats)
            <optgroup label="{{ $layer }}">
                @foreach($cats as $c)<option value="{{ $c->id }}" @selected($categoryId === $c->id)>{{ $c->name }}</option>@endforeach
            </optgroup>
        @endforeach
    </select>
    <select name="placement">
        <option value="">Расставленные и нет</option>
        <option value="unplaced" @selected($placement === 'unplaced')>Не расставлено</option>
        <option value="placed" @selected($placement === 'placed')>На плане</option>
    </select>
    <select name="status">
        <option value="">Кроме списанных</option>
        @foreach(\App\Enums\AssetStatus::cases() as $s)
            <option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>
        @endforeach
        <option value="all" @selected($status === 'all')>Все, со списанными</option>
    </select>
    <button class="btn">Показать</button>
    @if($search !== '' || $officeId || $categoryId || $placement || $status)<a class="btn link" href="{{ route('assets.index') }}">Сбросить</a>@endif
</form>

<p class="small muted">Найдено: <b>{{ $assets->total() }}</b></p>

<div class="table-wrap"><table>
    <tr><th>Единица</th><th>Инвентарный</th><th>Категория</th><th>Филиал</th><th>Место</th><th>МОЛ</th><th>Статус</th></tr>
    @forelse($assets as $a)
        <tr>
            <td>
                <a href="{{ route('assets.show', $a) }}">{{ $a->title }}</a>
                @if($a->accounting_name && $a->accounting_name !== $a->title)<div class="small muted">{{ $a->accounting_name }}</div>@endif
            </td>
            <td class="nowrap">{{ $a->inventory_number ?? '–' }}</td>
            <td>{{ $a->category->name }}<div class="small muted">{{ $a->category->layer->name }}</div></td>
            <td>{{ $a->office?->display_name ?? '–' }}</td>
            <td>
                @if($a->floor)
                    <a href="{{ route('floors.show', $a->floor) }}">{{ $a->floor->path }}</a>
                    @if($a->room)<div class="small muted">{{ $a->room->title }}</div>@endif
                @else
                    <span class="badge warn">не расставлено</span>
                @endif
            </td>
            <td>{{ $a->mol?->full_name ?? '–' }}</td>
            <td><span @class(['badge', 'mute' => $a->status === \App\Enums\AssetStatus::WrittenOff])>{{ $a->status->label() }}</span></td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">Ничего не нашлось.</td></tr>
    @endforelse
</table>
@include('partials.pager', ['paginator' => $assets])
</div>
@endsection
