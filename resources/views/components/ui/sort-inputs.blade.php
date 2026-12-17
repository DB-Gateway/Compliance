@props(['sort'])
@if ($sort['column'] !== '')
    <input type="hidden" name="sort_by" value="{{ $sort['column'] }}">
    <input type="hidden" name="sort" value="{{ $sort['direction'] }}">
@endif
