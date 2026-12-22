<div class="panel">
    <h2>Tracks</h2>
    @foreach($record?->tracks ?? [] as $track)
        <div class="track stack">
            <label>Track {{ $track->track_number }}
                <input name="existing_track_titles[{{ $track->id }}]" required value="{{ old('existing_track_titles.'.$track->id,$track->title) }}">
            </label>
            <audio controls preload="none" src="{{ asset('storage/'.$track->file_path) }}"></audio>
            <div class="bar flex">
                @foreach(['active'=>['Active','toggle','is_active'],'download'=>['Download','toggle-download','allow_download']] as $key=>[$text,$path,$field])
                    <label class="check">{{ $text }}
                        <input type="checkbox" name="existing_track_{{ $key }}[{{ $track->id }}]" value="1" @checked($track->$field ?? true)
                            data-toggle="{{ $base }}/track/{{ $track->id }}/{{ $path }}" data-flag="{{ $field }}">
                    </label>
                @endforeach
                <button type="button" class="btn danger" data-delete="{{ $base }}/track/{{ $track->id }}" data-name="{{ $track->title }}">Remove</button>
            </div>
        </div>
    @endforeach
    <label id="drop-tracks">Drop tracks here or choose files<input id="tracks" type="file" name="tracks[]" multiple accept=".mp3,.wav,.ogg,.flac,.m4a,.aac"></label>
    <div class="stack" id="track-titles"></div>
</div>
