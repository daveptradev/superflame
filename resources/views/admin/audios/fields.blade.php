<label>Title<input name="title" required value="{{ old('title',$record?->title) }}"></label>
<label>Artist<input name="artist" value="{{ old('artist',$record?->artist ?? 'SUPERFLAME') }}"></label>
<div class="grid pair">
    <label>Category<select name="category">
        @foreach(array_unique(array_filter(['EDIT PACK','TRACKS','ALBUM','EP','REMIX',$record?->category])) as $value)
            <option @selected(old('category',$record?->category ?? 'TRACKS')===$value)>{{ $value }}</option>
        @endforeach
    </select></label>
    <label>Release date<input type="date" name="release_date" value="{{ old('release_date',$record ? $record->release_date : today()->toDateString()) }}"></label>
</div>
<label>Audio URL<input name="audio_url" value="{{ old('audio_url',$record?->audio_url) }}"></label>
<label>Buy URL<input name="buy_url" value="{{ old('buy_url',$record?->buy_url) }}"></label>
<label>Buy label<input name="buy_label" value="{{ old('buy_label',$record?->buy_label ?? 'Buy Now') }}"></label>
