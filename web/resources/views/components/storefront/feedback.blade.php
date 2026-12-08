@if (session('status'))
    <p class="store-notice store-notice--status" role="status">{{ session('status') }}</p>
@endif

@if (session('cart_notice'))
    <p class="store-notice store-notice--alert" role="alert">{{ session('cart_notice') }}</p>
@endif

@if ($errors->any())
    <div class="store-notice store-notice--alert" role="alert" aria-labelledby="form-errors-title">
        <p id="form-errors-title">Please check the following before continuing:</p>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
