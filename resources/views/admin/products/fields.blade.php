<label>Product name<input name="name" required value="{{ old('name',$record?->name) }}"></label>
<div class="grid pair">
    <label>Price (Rp)<input type="number" name="price" min="0" required value="{{ old('price',$record?->price) }}"></label>
    <label>Sale price (Rp)<input type="number" name="saleprice" min="0" value="{{ old('saleprice',$record?->saleprice) }}"></label>
</div>
<label>Category<input name="category" value="{{ old('category',$record?->category) }}"></label>
@php($sizes = $record ? $record->sizes->pluck('stock','size')->all() : [])
<h2>Stock by size</h2>
<div class="sizes">
    @foreach(array_unique(array_merge(['S','M','L','XL','XXL'],array_keys($sizes))) as $size)
        @if($record)
            <input type="hidden" name="previous_sizes[{{ $size }}]" value="{{ $sizes[$size] ?? 0 }}">
        @endif
        <label>{{ $size }}<input type="number" min="0" required name="sizes[{{ $size }}]" value="{{ old('sizes.'.$size,$sizes[$size] ?? 0) }}"></label>
    @endforeach
</div>
@if($record && $record->stock != array_sum($sizes))
    <small>Recorded stock is {{ $record->stock }}. Size counts total {{ array_sum($sizes) }}. Changing a size will recalculate stock.</small>
@endif
