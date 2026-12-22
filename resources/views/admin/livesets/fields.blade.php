<label>Title<input name="title" required value="{{ old('title',$record?->title) }}"></label>
<div class="grid pair">
    <label>DJ<input name="dj" required value="{{ old('dj',$record?->dj) }}"></label>
    <label>Event<input name="event" value="{{ old('event',$record?->event) }}"></label>
    <label>Genre<input name="genre" value="{{ old('genre',$record?->genre) }}"></label>
    <label>Duration<input name="duration" value="{{ old('duration',$record?->duration) }}"></label>
</div>
<label>YouTube URL<input name="youtube_url" required value="{{ old('youtube_url',$record?->youtube_url) }}"></label>
<label>Audio URL<input name="audio_url" value="{{ old('audio_url',$record?->audio_url) }}"></label>
<label>Release date<input type="date" name="release_date" value="{{ old('release_date',$record?->release_date) }}"></label>
