<label>Title<input name="title" required value="{{ old('title',$record?->title) }}"></label>
<label>Location<input name="location" required value="{{ old('location',$record?->location) }}"></label>
<div class="grid pair">
    <label>Event date<input type="date" name="date" required value="{{ old('date',$record?->date) }}"></label>
    <label>Status<select name="status">
        @foreach(array_unique(array_filter(['upcoming','completed',$record?->status])) as $value)
            <option value="{{ $value }}" @selected(old('status',$record?->status)===$value)>{{ ucfirst($value) }}</option>
        @endforeach
    </select></label>
</div>
<label>Headliner DJ<input name="headliner" value="{{ old('headliner',$record?->headliner) }}"></label>
<label>Lineup<textarea name="lineup">{{ old('lineup',$record?->lineup) }}</textarea></label>
