<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Staff and supplier accounts</title>
</head>
<body>
    <main>
        <h1>Staff and supplier accounts</h1>
        <p>Manage outlet staff and supplier login accounts. Supplier businesses are existing supplier records; this page does not create supplier records.</p>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert">
                <p>Please review the account details.</p>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section aria-labelledby="create-account-title">
            <h2 id="create-account-title">Create a staff or supplier login</h2>
            <form method="POST" action="{{ route('owner.users.store') }}">
                @csrf
                <p>
                    <label for="account_type">Account type</label>
                    <select id="account_type" name="account_type" required>
                        <option value="">Choose account type</option>
                        <option value="OUTLET_STAFF" @selected(old('account_type') === 'OUTLET_STAFF')>Outlet staff account</option>
                        <option value="SUPPLIER" @selected(old('account_type') === 'SUPPLIER')>Supplier login account</option>
                    </select>
                </p>
                <p>
                    <label for="email">Login email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}"
                           autocomplete="username" maxlength="254" required>
                </p>
                <p>
                    <label for="outlet_id">Active outlet (for outlet staff)</label>
                    <select id="outlet_id" name="outlet_id">
                        <option value="">Choose an outlet</option>
                        @foreach ($outlets as $outlet)
                            <option value="{{ $outlet->outlet_id }}" @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                {{ $outlet->outlet_name }}
                            </option>
                        @endforeach
                    </select>
                    @error('outlet_id') <span>{{ $message }}</span> @enderror
                </p>
                <p>
                    <label for="supplier_id">Active supplier business record (for a supplier login)</label>
                    <select id="supplier_id" name="supplier_id">
                        <option value="">Choose a supplier business</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->supplier_id }}" @selected((string) old('supplier_id') === (string) $supplier->supplier_id)>
                                {{ $supplier->name }} — supplier record #{{ $supplier->supplier_id }}
                            </option>
                        @endforeach
                    </select>
                    @error('supplier_id') <span>{{ $message }}</span> @enderror
                </p>
                <p>
                    <label for="password">Temporary password</label>
                    <input id="password" name="password" type="password"
                           autocomplete="new-password" minlength="12" maxlength="72" required>
                    <span>Use 12 to 72 characters. Share credentials securely outside this page.</span>
                </p>
                <p>
                    <label for="password_confirmation">Confirm password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password"
                           autocomplete="new-password" minlength="12" maxlength="72" required>
                </p>
                <button type="submit">Create account</button>
            </form>
        </section>

        <section aria-labelledby="accounts-title">
            <h2 id="accounts-title">Existing login accounts</h2>
            @if ($accounts->isEmpty())
                <p>No outlet staff or supplier login accounts exist yet.</p>
            @else
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Login email</th>
                            <th scope="col">Account</th>
                            <th scope="col">Assigned business</th>
                            <th scope="col">Status</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($accounts as $account)
                            <tr>
                                <td>{{ $account->email }}</td>
                                <td>{{ $account->role === 'SUPPLIER' ? 'Supplier login account' : 'Outlet staff account' }}</td>
                                <td>
                                    @if ($account->role === 'SUPPLIER')
                                        Supplier business: {{ $account->supplier_name ?? 'Unavailable supplier record #'.$account->supplier_id }}
                                    @else
                                        Outlet: {{ $account->outlet_name ?? 'Unavailable outlet #'.$account->outlet_id }}
                                    @endif
                                </td>
                                <td>
                                    {{ $account->is_active ? 'Active account' : 'Inactive account' }}
                                    @if ($account->role === 'SUPPLIER' && ! $account->supplier_is_active)
                                        <br>Supplier record inactive or unavailable; sign-in is blocked.
                                    @elseif ($account->role === 'OUTLET_STAFF' && ! $account->outlet_is_active)
                                        <br>Outlet inactive or unavailable; sign-in is blocked.
                                    @endif
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('owner.users.status', ['user_id' => $account->user_id]) }}">
                                        @csrf
                                        <input type="hidden" name="is_active" value="{{ $account->is_active ? '0' : '1' }}">
                                        <button type="submit">{{ $account->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <p><a href="{{ route('owner.orders') }}">Back to customer orders</a></p>
    </main>
</body>
</html>
