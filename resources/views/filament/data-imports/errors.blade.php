<div class="fi-ta-text text-sm">
    @if ($errors->isEmpty())
        <p>Không có lỗi.</p>
    @else
        <ul class="list-disc space-y-1 ps-5">
            @foreach ($errors as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
</div>
