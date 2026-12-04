@extends('layouts.app')

@section('title')
    Company Wallet
@endsection

@php
    $selfView = $selfView ?? false;
    $backRoute = $selfView ? route('dashboard') : route('company.index');
    $canFilterBranch = $canFilterBranch ?? true;
    $canFilterUser = $canFilterUser ?? true;
    $canViewBalance = $canViewBalance ?? true;
@endphp

@section('content')

    <!--breadcrumb-->
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Company</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('dashboard') }}"><i class="bx bx-home-alt"></i></a>
                    </li>
                    @unless ($selfView)
                        <li class="breadcrumb-item"><a href="{{ route('company.index') }}">Company</a></li>
                    @endunless
                    <li class="breadcrumb-item active" aria-current="page">Wallet</li>
                </ol>
            </nav>
        </div>
        <div class="ms-auto">
            <div class="d-flex align-items-center gap-2 justify-content-lg-end">
                @can('Wallet Settings Show')
                    @unless ($selfView)
                        <a class="btn btn-grd-info text-light px-4"
                            href="{{ route('company.walletSettings.edit', $company->id) }}">
                            <i class="bx bx-cog"></i> API Rate Settings
                        </a>
                    @endunless
                @endcan
                <a class="btn btn-primary px-4" href="{{ $backRoute }}">
                    <i class="fadeIn animated bx bx-arrow-back"></i>Back
                </a>
            </div>
        </div>
    </div>
    <!--end breadcrumb-->

    <div class="row">
        @if ($canViewBalance)
            <div class="col-lg-4">
                <div class="card mt-4">
                    <div class="card-header text-center"><span class="fw-bold">{{ $company->name }}</span></div>
                    <div class="card-body text-center">
                        <p class="text-muted mb-1">Wallet Balance</p>
                        <h2 class="mb-3">&#8377;{{ number_format((float) $wallet->balance, 2) }}</h2>
                    </div>
                </div>

                @can('Wallet Management Edit')
                    <div class="card mt-4">
                        <div class="card-header text-center"><span class="fw-bold">Top Up Wallet</span></div>
                        <div class="card-body">
                            <form class="needs-validation" action="{{ route('company.wallet.topUp', $company->id) }}"
                                method="post" novalidate>
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label">Amount <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0.01" class="form-control" name="amount"
                                        value="{{ old('amount') }}" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Note <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="note"
                                        placeholder="e.g. Manual recharge" value="{{ old('note') }}" required>
                                </div>
                                <button type="submit" class="btn btn-grd-primary px-4 text-light w-100">Add Balance</button>
                            </form>
                        </div>
                    </div>
                @endcan
            </div>
        @endif

        {{-- Transaction history (Type/Amount/Balance After/Description) is a
        Super-Admin-only view -- the company itself only sees its balance
        plus a filterable log of who used which API, when, and the amount deducted.
        Branch/Employee see neither the balance nor financial columns, only
        the non-financial usage log/statement. --}}
        @unless ($selfView)
            <div class="col-lg-8">
                <div class="card mt-4">
                    <div class="card-header text-center"><span class="fw-bold">Transaction History</span></div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Type</th>
                                        <th>Amount</th>
                                        <th>Balance After</th>
                                        <th>Description</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($transactions as $transaction)
                                        <tr>
                                            <td>{{ format_datetime($transaction->created_at) }}</td>
                                            <td>
                                                @if ($transaction->type === 'credit')
                                                    <span class="badge bg-success text-light">Credit</span>
                                                @else
                                                    <span class="badge bg-danger text-light">Debit</span>
                                                @endif
                                            </td>
                                            <td>&#8377;{{ number_format((float) $transaction->amount, 2) }}</td>
                                            <td>&#8377;{{ number_format((float) $transaction->balance_after, 2) }}</td>
                                            <td>{{ $transaction->description }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center text-muted">No transactions yet.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-3">
                            {{ $transactions->links() }}
                        </div>
                    </div>
                </div>
            </div>
        @else
            <div class="{{ $canViewBalance ? 'col-lg-8' : 'col-lg-12' }}">
                <div class="card mt-4">
                    <div class="card-header text-center"><span class="fw-bold">API Usage</span></div>
                    <div class="card-body">
                        <form method="get" action="{{ route('company.wallet.mine') }}" class="row g-2 mb-3">
                            @if ($canFilterBranch)
                                <div class="col-md-3">
                                    <label class="form-label small text-muted mb-1">Branch</label>
                                    <select name="branch_user_id" class="form-select form-select-sm">
                                        <option value="">All Branches</option>
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}"
                                                {{ (string) ($filters['branch_user_id'] ?? '') === (string) $branch->id ? 'selected' : '' }}>
                                                {{ $branch->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            @if ($canFilterUser)
                                <div class="col-md-3">
                                    <label class="form-label small text-muted mb-1">User</label>
                                    <select name="actor_user_id" class="form-select form-select-sm">
                                        <option value="">All Users</option>
                                        @foreach ($users as $u)
                                            <option value="{{ $u->id }}"
                                                {{ (string) ($filters['actor_user_id'] ?? '') === (string) $u->id ? 'selected' : '' }}>
                                                {{ $u->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div class="col-md-2">
                                <label class="form-label small text-muted mb-1">API Type</label>
                                <select name="api_key" class="form-select form-select-sm">
                                    <option value="">All Types</option>
                                    @foreach (\App\Models\CompanyApiRate::FILTER_TYPES as $key => $label)
                                        <option value="{{ $key }}"
                                            {{ ($filters['api_key'] ?? '') === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small text-muted mb-1">From</label>
                                <input type="date" name="date_from" class="form-control form-control-sm"
                                    value="{{ $filters['date_from'] ?? '' }}">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small text-muted mb-1">To</label>
                                <input type="date" name="date_to" class="form-control form-control-sm"
                                    value="{{ $filters['date_to'] ?? '' }}">
                            </div>
                            <div class="col-12 d-flex gap-2 mt-2">
                                <button type="submit" class="btn btn-grd-primary btn-sm px-3 text-light">Filter</button>
                                <a href="{{ route('company.wallet.mine') }}" class="btn btn-outline-secondary btn-sm px-3">Reset</a>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Branch</th>
                                        <th>User</th>
                                        <th>API Type</th>
                                        @if ($canViewBalance)
                                            <th class="text-end">Amount Deducted</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($usage as $entry)
                                        <tr>
                                            <td>{{ format_datetime($entry->created_at) }}</td>
                                            <td>{{ optional($entry->branchUser)->name ?: '—' }}</td>
                                            <td>{{ optional($entry->actor)->name ?: '—' }}</td>
                                            <td>{{ \App\Models\CompanyApiRate::FILTER_TYPES[$entry->reference_type] ?? $entry->reference_type }}</td>
                                            @if ($canViewBalance)
                                                <td class="text-end text-nowrap">
                                                    @if ($entry->refund)
                                                        <span class="text-muted text-decoration-line-through">&#8377;{{ number_format((float) $entry->amount, 2) }}</span>
                                                        <span class="badge bg-success text-light">Refunded</span>
                                                    @else
                                                        &#8377;{{ number_format((float) $entry->amount, 2) }}
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ $canViewBalance ? 5 : 4 }}" class="text-center text-muted">No API usage found.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                                @if ($canViewBalance && $usage->total() > 0)
                                    <tfoot>
                                        <tr class="fw-bold">
                                            <td colspan="4">Total deducted (all pages, refunds excluded)</td>
                                            <td class="text-end text-nowrap">&#8377;{{ number_format($usageTotal, 2) }}</td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>

                        <div class="mt-3">
                            {{ $usage->links() }}
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    @if ($selfView)
        <div class="row">
            <div class="col-12">
                <div class="card mt-4">
                    <div class="card-header text-center"><span class="fw-bold">Usage Statement</span></div>
                    <div class="card-body">
                        <p class="text-muted small mb-3">
                            How many verification calls each user has made{{ $canViewBalance ? ' and the amount deducted for them' : '' }}
                            (respects the Branch/date filters above). A branch's row includes its employees' calls.
                            @if ($canViewBalance)
                                Failed calls are counted, but their refunded amounts are not.
                            @endif
                        </p>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        @foreach (\App\Models\CompanyApiRate::API_TYPES as $key => $label)
                                            <th class="text-center">{{ $label }}</th>
                                        @endforeach
                                        <th class="text-center">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($statementRows as $row)
                                        <tr>
                                            <td class="{{ $row['nested'] ? 'ps-4 text-muted' : '' }}">{{ $row['nested'] ? '↳ ' : '' }}{{ $row['name'] }}</td>
                                            @foreach (\App\Models\CompanyApiRate::API_TYPES as $key => $label)
                                                <td class="text-center">
                                                    {{ (int) ($row['counts'][$key] ?? 0) }}
                                                    @if ($canViewBalance && ! empty($row['counts'][$key]))
                                                        <div class="small text-muted text-nowrap">&#8377;{{ number_format($row['amounts'][$key] ?? 0, 2) }}</div>
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td class="text-center fw-semibold">
                                                {{ (int) array_sum($row['counts'] ?? []) }}
                                                @if ($canViewBalance)
                                                    <div class="small text-nowrap">&#8377;{{ number_format(array_sum($row['amounts'] ?? []), 2) }}</div>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ count(\App\Models\CompanyApiRate::API_TYPES) + 2 }}"
                                                class="text-center text-muted">No users found.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                                @if (! empty($statementRows))
                                    <tfoot>
                                        <tr class="fw-bold">
                                            <td>Total</td>
                                            @foreach (\App\Models\CompanyApiRate::API_TYPES as $key => $label)
                                                <td class="text-center">
                                                    {{ (int) ($statementTotals['counts'][$key] ?? 0) }}
                                                    @if ($canViewBalance)
                                                        <div class="small text-nowrap">&#8377;{{ number_format($statementTotals['amounts'][$key] ?? 0, 2) }}</div>
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td class="text-center">
                                                {{ (int) array_sum($statementTotals['counts']) }}
                                                @if ($canViewBalance)
                                                    <div class="small text-nowrap">&#8377;{{ number_format(array_sum($statementTotals['amounts']), 2) }}</div>
                                                @endif
                                            </td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection
