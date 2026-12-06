@php
    use Modules\Pdf\Enums\PdfDriver;
    $isRtl = app()->getLocale() === 'ar';
    $cairoRegular = base64_encode(file_get_contents(storage_path('fonts/Cairo-Regular.ttf')));
    $cairoBold = base64_encode(file_get_contents(storage_path('fonts/Cairo-Bold.ttf')));
    $brandName = setting('app_name') ?: $invoice->seller->legal_name;
    $logo = getLogoBase64();

    // DOMPDF multiplies line-height by Cairo's 1.874em ascent/descent and its 1.1 font-height ratio.
    $lineHeight = static fn (float $points): string => (
        ($pdfDriver ?? null) === PdfDriver::Dompdf ? $points / 2.0614 : $points
    ).'pt';

    $blocks = collect($layout['blocks'])->keyBy('key');
    $visible = fn (string $key): bool => (bool) ($blocks[$key]['visible'] ?? false);

    // Absolute placement in millimetres. $top overrides the block's y (used for continuation pages).
    $box = function (string $key, float $base, bool $fixedHeight = true, ?float $top = null) use ($blocks): string {
        $b = $blocks[$key];
        $css = sprintf('left:%smm;top:%smm;width:%smm;', $b['x'], $top ?? $b['y'], $b['w']);
        if ($fixedHeight) {
            $css .= sprintf('height:%smm;', $b['h']);
        }

        return $css.sprintf('font-size:%.2fpt;', $base * (float) $b['font']);
    };

    /*
     * Page plan for the items table. The header blocks (logo, title, parties, QR) stay on page 1; the totals,
     * payment summary and footer print on the last page. Item rows fill the space above the lowest block that
     * sits below them, and any rows that do not fit continue on the next page with the column headings repeated.
     * The row heights are estimates, so they are kept generous.
     */
    $pageBottom = 287.0;
    $pageTop = 12.0;
    $headerRowMm = 7.5;
    $rowMm = 9.6;
    $extraLineMm = 4.2;
    $skuMm = 3.2;
    $headerKeys = ['logo', 'brand', 'title', 'meta', 'seller', 'buyer', 'qr'];
    $trailingKeys = ['payment', 'totals', 'footer'];
    $itemsBlock = $blocks['items'];
    $charsPerLine = max(12, (int) floor($itemsBlock['w'] * 0.31 / 1.9));

    $rowHeight = function ($line) use ($rowMm, $extraLineMm, $skuMm, $charsPerLine): float {
        $descLines = max(1, (int) ceil(mb_strlen((string) $line->description) / $charsPerLine));

        return $rowMm + ($descLines - 1) * $extraLineMm + ($line->sku ? $skuMm : 0);
    };

    $lowestBelow = function (float $y, array $keys) use ($blocks, $visible, $pageBottom): float {
        $ys = collect($keys)
            ->filter(fn (string $key) => $visible($key) && $blocks[$key]['y'] > $y)
            ->map(fn (string $key) => (float) $blocks[$key]['y']);

        return $ys->isEmpty() ? $pageBottom : min($ys->all());
    };

    $lines = collect($invoice->lines)->values();
    $rows = $lines->map(fn ($line, $i) => ['line' => $line, 'h' => $rowHeight($line), 'n' => $i + 1])->all();
    $allNonItem = array_values(array_diff(array_keys($blocks->all()), ['items']));

    $pages = [];
    $itemsOn = $visible('items');
    // Custom text blocks print on the last page. Only those placed below the items table limit the rows.
    $customKeys = collect(array_keys($blocks->all()))->filter(fn ($k) => \Modules\Invoice\Support\InvoiceTemplateLayout::isCustom($k))->values()->all();
    $trailingTop = collect([...$trailingKeys, ...$customKeys])
        ->filter(fn ($k) => $visible($k) && (! \Modules\Invoice\Support\InvoiceTemplateLayout::isCustom($k) || $blocks[$k]['y'] > $itemsBlock['y']))
        ->map(fn ($k) => (float) $blocks[$k]['y']);
    $lastBottom = $trailingTop->isEmpty() ? $pageBottom : min($trailingTop->all());

    if (! $itemsOn || $rows === []) {
        $pages[] = ['items' => false, 'items_top' => 0.0, 'rows' => [], 'trailing' => true, 'first' => true];
    } else {
        // Page 1: rows that fit between the items block and the next block below it.
        $top1 = (float) $itemsBlock['y'];
        $bottom1 = $lowestBelow($top1, $allNonItem);
        $avail1 = $bottom1 - $top1 - $headerRowMm;
        $sumAll = array_sum(array_column($rows, 'h'));
        if ($sumAll <= $avail1) {
            $pages[] = ['items' => true, 'items_top' => $top1, 'rows' => $rows, 'trailing' => true, 'first' => true];
            $rows = [];
        } else {
            $take = [];
            $used = 0.0;
            while ($rows !== [] && ($used + $rows[0]['h'] <= $avail1 || $take === [])) {
                $used += $rows[0]['h'];
                $take[] = array_shift($rows);
            }
            $pages[] = ['items' => true, 'items_top' => $top1, 'rows' => $take, 'trailing' => false, 'first' => true];
        }

        // Continuation pages: repeat the column headings. The last page must leave room for the totals block.
        while ($rows !== []) {
            $availLast = $lastBottom - $pageTop - $headerRowMm;
            if (array_sum(array_column($rows, 'h')) <= $availLast) {
                $pages[] = ['items' => true, 'items_top' => $pageTop, 'rows' => $rows, 'trailing' => true, 'first' => false];
                $rows = [];
                break;
            }

            $availMid = $pageBottom - $pageTop - $headerRowMm;
            $take = [];
            $used = 0.0;
            while ($rows !== [] && ($used + $rows[0]['h'] <= $availMid || $take === [])) {
                $used += $rows[0]['h'];
                $take[] = array_shift($rows);
            }
            $pages[] = ['items' => true, 'items_top' => $pageTop, 'rows' => $take, 'trailing' => false, 'first' => false];
        }
    }

    // A page that holds no trailing blocks yet still needs them when no rows remain on a later page.
    if (! collect($pages)->contains(fn ($p) => $p['trailing'])) {
        $pages[] = ['items' => false, 'items_top' => 0.0, 'rows' => [], 'trailing' => true, 'first' => false];
    }

    $isCreditNote = $invoice->invoice_kind->isCreditNote();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number }}</title>
    <style>
        @font-face {
            font-family: 'Cairo';
            font-style: normal;
            font-weight: 400;
            src: url('data:font/truetype;base64,{{ $cairoRegular }}') format('truetype');
        }

        @font-face {
            font-family: 'Cairo';
            font-style: normal;
            font-weight: 700;
            src: url('data:font/truetype;base64,{{ $cairoBold }}') format('truetype');
        }

        body {
            margin: 0;
            padding: 0;
            background: #ffffff;
            color: #243247;
            font-family: 'Cairo', 'DejaVu Sans', sans-serif;
            font-size: 9pt;
            line-height: {{ $lineHeight(14) }};
            direction: ltr;
            text-align: left;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            border-spacing: 0;
            direction: ltr;
        }

        td, th {
            padding: 0;
            vertical-align: top;
        }

        strong {
            font-weight: 700;
        }

        .page {
            position: relative;
            width: 210mm;
            height: 297mm;
            page-break-after: always;
        }

        .page.last {
            page-break-after: auto;
        }

        .block {
            position: absolute;
        }

        .block-heading {
            margin: 0 0 4pt;
            color: #607084;
            font-size: 8pt;
            line-height: {{ $lineHeight(12) }};
            font-weight: 700;
        }

        .brand-name {
            color: #12334b;
            font-weight: 700;
            line-height: {{ $lineHeight(18) }};
        }

        .document-title {
            margin: 0;
            color: #516174;
            font-size: 19pt;
            line-height: {{ $lineHeight(25) }};
            font-weight: 700;
            text-align: right;
        }

        .reference-number {
            display: block;
            margin-top: 4pt;
            color: #607084;
            font-size: 8pt;
            line-height: {{ $lineHeight(12) }};
            text-align: right;
        }

        .meta-label {
            display: block;
            color: #607084;
            font-size: 7.5pt;
            line-height: {{ $lineHeight(11) }};
            margin-bottom: 3pt;
        }

        .meta-value {
            color: #243247;
            font-weight: 700;
            line-height: {{ $lineHeight(14) }};
        }

        .party-content {
            color: #516174;
            line-height: {{ $lineHeight(13) }};
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .items-table th {
            padding: 6pt 4pt;
            background: #edf2f6;
            border-top: 1px solid #dce3e9;
            border-bottom: 1px solid #cbd5df;
            color: #243247;
            font-size: 7.5pt;
            line-height: {{ $lineHeight(11) }};
            font-weight: 700;
            text-align: left;
        }

        .items-table td {
            padding: 6pt 4pt;
            border-bottom: 1px solid #e5eaf0;
            color: #243247;
            line-height: {{ $lineHeight(13) }};
        }

        .numeric {
            direction: ltr;
            text-align: right !important;
            white-space: nowrap;
        }

        .line-sku {
            display: block;
            margin-top: 2pt;
            color: #6b7b8e;
            font-size: 7pt;
            line-height: {{ $lineHeight(10) }};
        }

        .summary-table td {
            padding: 4pt 0;
            color: #516174;
            line-height: {{ $lineHeight(13) }};
        }

        .summary-table tr + tr td {
            border-top: 1px solid #e5eaf0;
        }

        .summary-amount {
            color: #243247;
            font-weight: 700;
            text-align: right;
            white-space: nowrap;
        }

        .grand-total td {
            padding: 8pt 6pt;
            border-top: 2pt solid #f57c00;
            border-bottom: 1px solid #dce3e9;
            background: #f4f7fa;
            color: #142c43;
            font-size: 12pt;
            font-weight: 700;
        }

        .net-paid td {
            color: #246348;
            font-weight: 700;
        }

        .transaction-id, .tax-note {
            display: block;
            margin-top: 2pt;
            color: #6b7b8e;
            font-size: 7pt;
            line-height: {{ $lineHeight(11) }};
        }

        .refund {
            color: #a53125 !important;
        }

        .discount {
            color: #a65210 !important;
        }

        .qr-frame {
            display: block;
            width: 100%;
            height: 100%;
        }

        .ltr {
            display: inline-block;
            direction: ltr;
            unicode-bidi: embed;
        }
    </style>
</head>
<body>
@foreach($pages as $pageIndex => $page)
<div class="page{{ $loop->last ? ' last' : '' }}">

    @if($page['first'])
        @if($visible('logo') && $logo)
            <div class="block" style="{{ $box('logo', 9) }}">
                <img alt="logo" src="{{ $logo }}" style="width: 100%; height: 100%;">
            </div>
        @endif

        @if($visible('brand'))
            <div class="block brand-name" style="{{ $box('brand', 14) }}">{{ $brandName }}</div>
        @endif

        @if($visible('title'))
            <div class="block" style="{{ $box('title', 9) }}">
                <h1 class="document-title">
                    {{ $isCreditNote ? __('invoice::invoices.show.credit_note') : __('invoice::invoices.show.invoice') }}
                </h1>
                @if($invoice->referenceInvoice)
                    <span class="reference-number">
                        @lang('invoice::invoices.show.reference_invoice'):
                        <span dir="ltr">{{ $invoice->referenceInvoice->invoice_number }}</span>
                    </span>
                @endif
            </div>
        @endif

        @if($visible('meta'))
            <div class="block" style="{{ $box('meta', 9) }}">
                <table>
                    <tr>
                        <td style="width: 34%;">
                            <span class="meta-label">@lang('invoice::invoices.show.invoice_number')</span>
                            <span class="meta-value ltr" dir="ltr">{{ $invoice->invoice_number }}</span>
                        </td>
                        <td style="width: 33%; padding-left: 10pt;">
                            <span class="meta-label">@lang('invoice::invoices.show.invoice_date')</span>
                            <span class="meta-value ltr" dir="ltr">{{ dateTimeFormat($invoice->issued_at) }}</span>
                        </td>
                        <td style="width: 33%; padding-left: 10pt;">
                            <span class="meta-label">@lang('invoice::invoices.show.branch')</span>
                            <span class="meta-value">{{ $invoice->branch->name }}</span>
                        </td>
                    </tr>
                </table>
            </div>
        @endif

        @if($visible('seller'))
            <div class="block" style="{{ $box('seller', 8.5) }}">
                <div class="block-heading">@lang('invoice::invoices.show.seller')</div>
                <div class="party-content">
                    @include('pdf::invoices.partials.party', ['party' => $invoice->seller])
                </div>
            </div>
        @endif

        @if($visible('buyer'))
            <div class="block" style="{{ $box('buyer', 8.5) }}">
                <div class="block-heading">@lang('invoice::invoices.show.billing_address')</div>
                <div class="party-content">
                    @include('pdf::invoices.partials.party', ['party' => $invoice->buyer])
                </div>
            </div>
        @endif

        @if($visible('qr'))
            <div class="block" style="{{ $box('qr', 8) }}">
                <img class="qr-frame" alt="QR code" src="data:image/svg+xml;base64,{{ base64_encode($invoice->getQrCodeSvg()) }}">
            </div>
        @endif
    @endif

    @if($page['items'])
        <div class="block" style="{{ $box('items', 8.5, false, $page['items_top']) }}">
            <table class="items-table">
                <colgroup>
                    <col style="width: 5%;">
                    <col style="width: 31%;">
                    <col style="width: 14%;">
                    <col style="width: 9%;">
                    <col style="width: 14%;">
                    <col style="width: 12%;">
                    <col style="width: 15%;">
                </colgroup>
                <thead>
                <tr>
                    <th style="text-align: center;">#</th>
                    <th>@lang('invoice::invoices.show.description')</th>
                    <th class="numeric">@lang('invoice::invoices.show.unit_price')</th>
                    <th class="numeric">@lang('invoice::invoices.show.quantity')</th>
                    <th class="numeric">@lang('invoice::invoices.show.sub_total')</th>
                    <th class="numeric">@lang('invoice::invoices.show.total_tax')</th>
                    <th class="numeric">@lang('invoice::invoices.show.total')</th>
                </tr>
                </thead>
                <tbody>
                @foreach($page['rows'] as $row)
                    @php $line = $row['line']; @endphp
                    <tr>
                        <td style="text-align: center; color: #607084;">{{ $row['n'] }}</td>
                        <td>
                            <div>{{ $line->description }}</div>
                            @if($line->sku)
                                <span class="line-sku">{{ $line->sku }}</span>
                            @endif
                        </td>
                        <td class="numeric">{{ $line->unit_price->format() }}</td>
                        <td class="numeric">{{ rtrim(rtrim(number_format((float) $line->quantity, 4, '.', ''), '0'), '.') }}</td>
                        <td class="numeric">{{ $line->line_total_excl_tax->format() }}</td>
                        <td class="numeric">{{ $line->tax_amount->format() }}</td>
                        <td class="numeric"><strong>{{ $line->line_total_incl_tax->format() }}</strong></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($page['trailing'])
        @if($visible('payment') && $invoice->allocations->count() > 0)
            <div class="block" style="{{ $box('payment', 8.5) }}">
                <div class="block-heading">@lang('invoice::invoices.show.payment_summary')</div>
                <table class="summary-table">
                    @foreach($invoice->allocations as $allocation)
                        <tr>
                            <td>
                                {{ $allocation->payment->method->trans() }}
                                @if($allocation->payment->type->isRefund())
                                    <span class="refund">({{ $allocation->payment->type->trans() }})</span>
                                @endif
                                @if($allocation->payment->transaction_id)
                                    <span class="transaction-id">
                                        @lang('invoice::invoices.show.transaction_id'):
                                        <span dir="ltr">{{ $allocation->payment->transaction_id }}</span>
                                    </span>
                                @endif
                            </td>
                            <td class="summary-amount {{ $allocation->payment->type->isRefund() ? 'refund' : '' }}">
                                {{ $allocation->amount->format() }}
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif

        @if($visible('totals'))
            <div class="block" style="{{ $box('totals', 8.5) }}">
                <table class="summary-table">
                    <tr>
                        <td>@lang('invoice::invoices.show.sub_total')</td>
                        <td class="summary-amount">{{ $invoice->subtotal->format() }}</td>
                    </tr>
                    @foreach($invoice->discounts as $discount)
                        <tr>
                            <td>
                                @lang('invoice::invoices.show.discount')
                                @if($discount->name)
                                    <span>({{ $discount->name }})</span>
                                @endif
                            </td>
                            <td class="summary-amount discount">{{ $discount->amount->format() }}</td>
                        </tr>
                    @endforeach
                    @foreach($taxSummary as $tax)
                        <tr>
                            <td>
                                {{ data_get($tax, 'name') }}
                                <span class="tax-note">
                                    {{ data_get($tax, 'scope') === 'product'
                                        ? __('tax::taxes.display.product_tax')
                                        : __('tax::taxes.display.global_tax') }}
                                    -
                                    {{ data_get($tax, 'type') === 'inclusive'
                                        ? __('tax::taxes.display.inclusive_tax')
                                        : __('tax::taxes.display.exclusive_tax') }}
                                    - {{ (float) data_get($tax, 'rate') }}%
                                </span>
                            </td>
                            <td class="summary-amount">{{ data_get($tax, 'amount')->format() }}</td>
                        </tr>
                    @endforeach
                    <tr class="grand-total">
                        <td>@lang('invoice::invoices.show.total')</td>
                        <td class="summary-amount">{{ $invoice->total->format() }}</td>
                    </tr>
                    @if(!$isCreditNote)
                        <tr>
                            <td>@lang('invoice::invoices.show.paid_amount')</td>
                            <td class="summary-amount">{{ $invoice->paid_amount->format() }}</td>
                        </tr>
                        <tr>
                            <td>@lang('invoice::invoices.show.refunded_amount')</td>
                            <td class="summary-amount">{{ $invoice->refunded_amount->format() }}</td>
                        </tr>
                        <tr class="net-paid">
                            <td>@lang('invoice::invoices.show.net_paid')</td>
                            <td class="summary-amount">{{ $invoice->net_paid->format() }}</td>
                        </tr>
                    @endif
                </table>
            </div>
        @endif

        @foreach($customKeys as $customKey)
            @if($visible($customKey))
                <div class="block" style="{{ $box($customKey, 8.5) }}">
                    @if(trim((string) ($blocks[$customKey]['title'] ?? '')) !== '')
                        <div class="block-heading">{{ $blocks[$customKey]['title'] }}</div>
                    @endif
                    @if(trim((string) ($blocks[$customKey]['body'] ?? '')) !== '')
                        <div class="party-content">{!! nl2br(e($blocks[$customKey]['body'])) !!}</div>
                    @endif
                </div>
            @endif
        @endforeach

        @if($visible('footer'))
            <div class="block" style="{{ $box('footer', 7) }}color: #6b7b8e;">
                <strong>@lang('invoice::invoices.show.document_id'):</strong>
                <span class="ltr" dir="ltr">{{ $invoice->uuid }}</span>
            </div>
        @endif
    @endif

</div>
@endforeach
</body>
</html>
