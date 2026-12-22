@extends('layouts.admin')
@section('content')
@php
    $base = url('admin/'.$kind);
    $label = ($record ? 'Edit ' : 'Add ').rtrim($kind,'s');
    $action = $record ? $base.'/'.$record->id : $base;
@endphp
<div class="bar title">
    <div class="flex">
        <a class="icon prev" aria-label="Back to {{ $kind }}" href="{{ $base }}"><i data-i="next"></i></a>
        <h1>{{ $label }}</h1>
    </div>
    @if($record)
        <button class="btn danger" data-delete="{{ $action }}" data-name="{{ $record->name ?? $record->title }}">Delete</button>
    @endif
</div>
<form class="editor grid" action="{{ $action }}" method="post" enctype="multipart/form-data">
    @csrf
    @if($record) @method('PUT') @endif
    <section>
        <div class="panel">
            <h2>Details</h2>
            @include('admin.'.$kind.'.fields')
            <label>Description<textarea name="description">{{ old('description',$record?->description) }}</textarea></label>
        </div>
        @if($kind === 'audios')
            @include('admin.audios.tracks')
        @endif
    </section>
    <section>
        <div class="panel">
            <h2>{{ $kind==='products'?'Product image':($kind==='events'?'Event flyer':'Cover image') }}</h2>
            <img id="cover" alt="" @if($record?->image) src="{{ asset('storage/'.$record->image) }}" @else hidden @endif>
            <label>{{ $record?'Replace image':'Choose image' }}
                <input type="file" name="image" accept="image/*" @required(!$record)>
            </label>
        </div>
        @if($kind==='products')
            <div class="panel">
                <h2>Gallery</h2>
                @if($record)
                    <div class="gallery">
                        @foreach($record->images as $photo)
                            <div>
                                <img alt="" src="{{ asset('storage/'.$photo->image) }}">
                                <button type="button" class="btn danger" data-delete="{{ $base }}/gallery/{{ $photo->id }}" data-name="Gallery image {{ $loop->iteration }}">Remove</button>
                            </div>
                        @endforeach
                    </div>
                @endif
                <label>Add images<input type="file" name="gallery[]" accept="image/*" multiple></label>
                @if($record?->size_chart)<img alt="Size chart" src="{{ asset($record->size_chart) }}">@endif
                <label>Size chart<input type="file" name="size_chart" accept="image/*"></label>
            </div>
        @endif
    </section>
    <div class="flex form-foot">
        <a class="btn" href="{{ $base }}">Cancel</a>
        <button type="submit" class="btn primary">{{ $record?'Save changes':$label }}</button>
    </div>
</form>
@endsection
