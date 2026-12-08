@if (session('status'))
    <div class="portal-feedback portal-feedback--success" role="status">
        <span class="portal-feedback__mark" aria-hidden="true">✓</span>
        <p>{{ session('status') }}</p>
    </div>
@endif

@if ($errors->any())
    <div class="portal-feedback portal-feedback--error" role="alert">
        <strong>Please review the highlighted details.</strong>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
