@extends('pdf::print.layout')

{{--
    58mm and 80mm invoice receipts. They use the same print layout, classes and roll profile as the POS bill and the
    kiosk receipt, so an invoice printed on a roll looks like the bill the counter already prints.
    Blocks print top to bottom in the order saved in the template. Custom text blocks print where they are placed.
--}}

@php
    $paperWidthMm = (int) ($paperWidthMm ?? 80);
    $isNarrow = $paperWidthMm <= 58;
    $logo = getLogoBase64();
    $logo = str_ends_with((string) $logo, ',') ? null : $logo;
    $brandName = setting('app_name') ?: $invoice->seller->legal_name;
    $isCreditNote = $invoice->invoice_kind->isCreditNote();

    // Body text size of the roll; each block scales it by its own font factor.
    $base = $isNarrow ? 8 : 9;
    $blocks = collect($layout['blocks']);
    $blockFor = fn (string $key) => $blocks->firstWhere('key', $key);
    $size = fn (string $key, float $scale = 1.0): string => sprintf('font-size:%.2fpt;', $base * $scale * (float) ($blockFor($key)['font'] ?? 1));
    $lines = collect($invoice->lines)->values();
    $taxRows = collect($taxSummary);
    $qty = fn ($n): string => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.') ?: '0';
@endphp

@section('title', $invoice->invoice_number)

@section('content')
    <style>
        .party-name { font-weight: 700; }
        .party-text, .party-contact { font-size: 7.5pt; }
        .receipt-custom-body { white-space: normal; }
    </style>

    @foreach($blocks as $block)
        @continue(! $block['visible'])
        @php $key = $block['key']; @endphp

        @if($key === 'logo')
            @if($logo)
                <section class="section text-center" style="{{ $size('logo') }}">
                    <img class="logo" alt="logo" src="{{ $logo }}">
                </section>
            @endif
        @elseif($key === 'brand')
            <div class="bill-brand" style="{{ $size('brand', 1.15) }}">{{ $brandName }}</div>
        @elseif($key === 'title')
            <div class="bill-ticket-title" style="{{ $size('title', 1.1) }}">
                {{ $isCreditNote ? __('invoice::invoices.show.credit_note') : __('invoice::invoices.show.invoice') }}
            </div>
            @if($invoice->referenceInvoice)
                <div class="bill-brand-subtitle" style="{{ $size('title', 0.9) }}">
                    @lang('invoice::invoices.show.reference_invoice'):
                    <span class="mono">{{ $invoice->referenceInvoice->invoice_number }}</span>
                </div>
            @endif
        @elseif($key === 'meta')
            <div class="bill-order-number" style="{{ $size('meta', 1.1) }}">#{{ $invoice->invoice_number }}</div>
            <div class="bill-order-date" style="{{ $size('meta') }}">
                <span class="bill-order-date-label">@lang('invoice::invoices.show.invoice_date')</span>
                <span class="bill-order-date-value">{{ dateTimeFormat($invoice->issued_at) }}</span>
            </div>
            <div class="bill-details-row" style="{{ $size('meta') }}">
                <div class="bill-details-label">@lang('invoice::invoices.show.branch')</div>
                <div class="bill-details-value">{{ $invoice->branch->name }}</div>
            </div>
        @elseif($key === 'seller')
            <section class="section" style="{{ $size('seller') }}">
                <h2 class="section-title">@lang('invoice::invoices.show.seller')</h2>
                @include('pdf::invoices.partials.party', ['party' => $invoice->seller])
            </section>
        @elseif($key === 'buyer')
            <section class="section" style="{{ $size('buyer') }}">
                <h2 class="section-title">@lang('invoice::invoices.show.billing_address')</h2>
                @include('pdf::invoices.partials.party', ['party' => $invoice->buyer])
            </section>
        @elseif($key === 'items' && $lines->isNotEmpty())
            <section class="section" style="{{ $size('items') }}">
                <h2 class="section-title">@lang('printer::thermal_print.items')</h2>

                @if(! $isNarrow)
                    <div class="items-head">
                        <div>@lang('printer::thermal_print.description')</div>
                        <div class="text-end">@lang('printer::thermal_print.qty')</div>
                        <div class="text-end">@lang('printer::thermal_print.amount')</div>
                    </div>
                @endif

                <div class="items">
                    @foreach($lines as $line)
                        <article class="item">
                            @if($isNarrow)
                                <div class="compact-item-top">
                                    <div class="item-main"><div class="item-name">{{ $line->description }}</div></div>
                                    <div class="item-amount"><span class="number">{{ $line->line_total_incl_tax->format() }}</span></div>
                                </div>
                                <div class="compact-item-meta">
                                    <div><span class="number">{{ $qty($line->quantity) }}</span> x <span class="number">{{ $line->unit_price->format() }}</span></div>
                                    @if($line->tax_amount->amount() > 0)
                                        <div>@lang('printer::thermal_print.tax') <span class="number">{{ $line->tax_amount->format() }}</span></div>
                                    @endif
                                </div>
                            @else
                                <div class="item-grid">
                                    <div class="item-main">
                                        <div class="item-name">{{ $line->description }}</div>
                                        <div class="item-caption">
                                            @lang('printer::thermal_print.unit'): <span class="number">{{ $line->unit_price->format() }}</span>
                                            @if($line->tax_amount->amount() > 0)
                                                | @lang('printer::thermal_print.tax'): <span class="number">{{ $line->tax_amount->format() }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="item-qty"><span class="number">{{ $qty($line->quantity) }}</span></div>
                                    <div class="item-amount"><span class="number">{{ $line->line_total_incl_tax->format() }}</span></div>
                                </div>
                            @endif
                            @if($line->sku)
                                <div class="item-caption">{{ $line->sku }}</div>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @elseif($key === 'totals')
            <section class="section" style="{{ $size('totals') }}">
                <h2 class="section-title">@lang('printer::thermal_print.summary')</h2>
                <div class="summary-box">
                    <div class="summary-row">
                        <div class="summary-label">@lang('printer::thermal_print.subtotal')</div>
                        <div class="summary-value"><span class="number">{{ $invoice->subtotal->format() }}</span></div>
                    </div>

                    @foreach($invoice->discounts as $discount)
                        <div class="summary-row">
                            <div class="summary-label">
                                @lang('invoice::invoices.show.discount')@if($discount->name) ({{ $discount->name }})@endif
                            </div>
                            <div class="summary-value">-<span class="number">{{ $discount->amount->format() }}</span></div>
                        </div>
                    @endforeach

                    {{-- GST rows arrive split: CGST and SGST for a local supply, IGST for an inter-state supply. --}}
                    @foreach($taxRows as $tax)
                        <div class="summary-row">
                            <div class="summary-label">
                                {{ data_get($tax, 'name') }}
                                <span class="secondary">· <span class="number">{{ (float) data_get($tax, 'rate') }}%</span></span>
                            </div>
                            <div class="summary-value"><span class="number">{{ data_get($tax, 'amount')->format() }}</span></div>
                        </div>
                    @endforeach

                    <div class="summary-row total">
                        <div class="summary-label">@lang('printer::thermal_print.total')</div>
                        <div class="summary-value"><span class="number">{{ $invoice->total->format() }}</span></div>
                    </div>

                    @if(! $isCreditNote)
                        <div class="summary-row">
                            <div class="summary-label">@lang('invoice::invoices.show.paid_amount')</div>
                            <div class="summary-value"><span class="number">{{ $invoice->paid_amount->format() }}</span></div>
                        </div>
                        <div class="summary-row">
                            <div class="summary-label">@lang('invoice::invoices.show.refunded_amount')</div>
                            <div class="summary-value"><span class="number">{{ $invoice->refunded_amount->format() }}</span></div>
                        </div>
                        <div class="summary-row balance">
                            <div class="summary-label">@lang('invoice::invoices.show.net_paid')</div>
                            <div class="summary-value"><span class="number">{{ $invoice->net_paid->format() }}</span></div>
                        </div>
                    @endif
                </div>
            </section>
        @elseif($key === 'payment' && $invoice->allocations->count() > 0)
            <section class="section" style="{{ $size('payment') }}">
                <h2 class="section-title">@lang('printer::thermal_print.payments')</h2>
                <div class="payment-list">
                    @foreach($invoice->allocations as $allocation)
                        <div class="payment-row">
                            <div>
                                <div class="payment-method">
                                    {{ $allocation->payment->method->trans() }}
                                    @if($allocation->payment->type->isRefund()) ({{ $allocation->payment->type->trans() }})@endif
                                </div>
                                @if($allocation->payment->transaction_id)
                                    <div class="payment-detail mono">@lang('invoice::invoices.show.transaction_id'): {{ $allocation->payment->transaction_id }}</div>
                                @endif
                            </div>
                            <div class="payment-amount"><span class="number">{{ $allocation->amount->format() }}</span></div>
                        </div>
                    @endforeach
                </div>
            </section>
        @elseif($key === 'qr')
            <section class="section text-center" style="{{ $size('qr') }}">
                <img class="qrcode" alt="QR code" src="data:image/svg+xml;base64,{{ base64_encode($invoice->getQrCodeSvg()) }}">
            </section>
        @elseif($key === 'footer')
            <section class="section text-center secondary" style="{{ $size('footer', 0.9) }}">
                <div>@lang('printer::thermal_print.thank_you_for_your_visit')</div>
                <div>
                    <strong>@lang('invoice::invoices.show.document_id'):</strong>
                    <span class="mono">{{ $invoice->uuid }}</span>
                </div>
            </section>
        @elseif(\Modules\Invoice\Support\InvoiceTemplateLayout::isCustom($key))
            <section class="section" style="{{ $size($key) }}">
                @if(trim((string) ($block['title'] ?? '')) !== '')
                    <h2 class="section-title">{{ $block['title'] }}</h2>
                @endif
                @if(trim((string) ($block['body'] ?? '')) !== '')
                    <div class="receipt-custom-body">{!! nl2br(e($block['body'])) !!}</div>
                @endif
            </section>
        @endif
    @endforeach
@endsection
