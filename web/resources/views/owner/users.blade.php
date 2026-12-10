@extends('layouts.internal')

@section('title', 'Staff and supplier accounts')
@section('page-eyebrow', 'Owner workspace')
@section('page-title', 'Team access')
@section('page-description', 'Create and manage login access for outlet staff and existing supplier businesses.')

@section('content')
    <div class="portal-stack">
        <section class="portal-panel" aria-labelledby="create-account-title">
            <div class="portal-panel__heading">
                <div>
                    <h2 id="create-account-title">Create a staff or supplier login</h2>
                    <p>Supplier login accounts are linked to an existing supplier business record.</p>
                </div>
            </div>

            <form class="portal-form portal-form--grid" method="POST" action="{{ route('owner.users.store') }}">
                @csrf
                <div class="portal-field">
                    <label for="account_type">Account type</label>
                    <select id="account_type" name="account_type" required>
                        <option value="">Choose account type</option>
                        <option value="OUTLET_STAFF" @selected(old('account_type') === 'OUTLET_STAFF')>Outlet staff account</option>
                        <option value="SUPPLIER" @selected(old('account_type') === 'SUPPLIER')>Supplier login account</option>
                    </select>
                    @error('account_type') <span class="portal-field__error">{{ $message }}</span> @enderror
                </div>

                <div class="portal-field">
                    <label for="email">Login email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}"
                           autocomplete="username" maxlength="254" required>
                    @error('email') <span class="portal-field__error">{{ $message }}</span> @enderror
                </div>

                <div class="portal-field">
                    <label for="outlet_id">Outlet assignment <span class="portal-field__hint">(required for outlet staff)</span></label>
                    <select id="outlet_id" name="outlet_id">
                        <option value="">Choose an active outlet</option>
                        @foreach ($outlets as $outlet)
                            <option value="{{ $outlet->outlet_id }}" @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                {{ $outlet->outlet_name }}
                            </option>
                        @endforeach
                    </select>
                    @error('outlet_id') <span class="portal-field__error">{{ $message }}</span> @enderror
                </div>

                <div class="portal-field">
                    <label for="supplier_id">Supplier business assignment <span class="portal-field__hint">(required for supplier login)</span></label>
                    <select id="supplier_id" name="supplier_id">
                        <option value="">Choose an active supplier business</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->supplier_id }}" @selected((string) old('supplier_id') === (string) $supplier->supplier_id)>
                                {{ $supplier->name }} — supplier record #{{ $supplier->supplier_id }}
                            </option>
                        @endforeach
                    </select>
                    @error('supplier_id') <span class="portal-field__error">{{ $message }}</span> @enderror
                </div>

                <div class="portal-field">
                    <label for="password">Temporary password</label>
                    <input id="password" name="password" type="password" autocomplete="new-password"
                           minlength="12" maxlength="72" required>
                    <small>Use 12 to 72 characters. Share credentials securely outside this page.</small>
                    @error('password') <span class="portal-field__error">{{ $message }}</span> @enderror
                </div>

                <div class="portal-field">
                    <label for="password_confirmation">Confirm temporary password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password"
                           autocomplete="new-password" minlength="12" maxlength="72" required>
                    @error('password_confirmation') <span class="portal-field__error">{{ $message }}</span> @enderror
                </div>

                <div class="portal-form__actions portal-field--wide">
                    <button class="portal-button" type="submit">Create account</button>
                </div>
            </form>
        </section>

        <section class="portal-panel" aria-labelledby="accounts-title">
            <div class="portal-panel__heading">
                <div>
                    <h2 id="accounts-title">Existing login accounts</h2>
                    @if ($filteredOutletId)
                        <p>Filtered by outlet · <a href="{{ route('owner.users') }}">Show all accounts</a></p>
                    @endif
                    <p>Inactive accounts and accounts whose assigned business is inactive cannot sign in.</p>
                </div>
            </div>

            @if ($accounts->isEmpty())
                <div class="portal-empty-state">
                    <strong>No team accounts yet</strong>
                    <p>Create an outlet staff or supplier login using the form above.</p>
                </div>
            @else
                <div class="portal-table-wrap">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Login email</th>
                                <th scope="col">Account type</th>
                                <th scope="col">Assigned business</th>
                                <th scope="col">Account status</th>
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
                                            <strong>Outlet:</strong> {{ $account->outlet_name ?? 'Unavailable outlet #'.$account->outlet_id }}
                                        @endif
                                    </td>
                                    <td>
                                        <span @class(['portal-status', 'portal-status--active' => $account->is_active, 'portal-status--inactive' => ! $account->is_active])>
                                            {{ $account->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                        @if ($account->role === 'SUPPLIER' && ! $account->supplier_is_active)
                                            <small class="portal-field__hint">Supplier record inactive or unavailable; sign-in is blocked.</small>
                                        @elseif ($account->role === 'OUTLET_STAFF' && ! $account->outlet_is_active)
                                            <small class="portal-field__hint">Outlet inactive or unavailable; sign-in is blocked.</small>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('owner.users.status', ['user_id' => $account->user_id]) }}">
                                            @csrf
                                            <input type="hidden" name="is_active" value="{{ $account->is_active ? '0' : '1' }}">
                                            @if ($account->is_active)
                                                <button class="portal-button portal-button--danger" type="submit">Deactivate</button>
                                            @else
                                                <button class="portal-button portal-button--success" type="submit">Reactivate</button>
                                            @endif
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
