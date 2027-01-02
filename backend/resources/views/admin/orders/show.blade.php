@extends('admin.layouts.app')

@section('title', 'Pesanan #' . $order->order_number)

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Pesanan #{{ $order->order_number }}</h1>
      <div class="page-subtitle meta-row" style="font-size:13px;">
        <span>{{ $order->store?->store_name ?? 'Toko' }}</span>
        @if (!empty($order->store?->store_code))
          <span class="sku-tag">{{ $order->store->store_code }}</span>
        @endif
        <span class="meta-dot" aria-hidden="true">&middot;</span>
        <span>Sales: {{ $order->user?->name ?? 'Sales' }}</span>
        <span class="meta-dot" aria-hidden="true">&middot;</span>
        <span class="tabular">{{ $order->created_at->format('d M Y, H:i') }}</span>
      </div>
    </div>
    <div class="header-actions">
      <a href="{{ route('admin.orders.index') }}" class="btn btn-outline">Kembali ke Pesanan</a>
    </div>
  </div>

  <div class="two-col">
    <div style="display:flex; flex-direction:column; gap:16px;">
      <section class="card card-flush">
        <header class="card-header">
          <h2 class="card-title">Rincian Item &amp; Pengaturan Diskon</h2>
          <span class="badge badge-primary tabular">{{ $order->items->count() }} item</span>
        </header>
        <div class="table-scroll" role="region" aria-label="Rincian item pesanan" tabindex="0">
          <table class="data-table">
            <thead>
              <tr>
                <th scope="col">Produk</th>
                <th scope="col" class="text-right">Qty &amp; Harga</th>
                <th scope="col">Diskon (%)</th>
                <th scope="col" class="text-right">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($order->items as $item)
                <tr>
                  <td>
                    <div class="fw-600" style="color:var(--text-primary);">{{ $item->product?->product_name ?? 'Produk' }}</div>
                    @if ($item->is_discount_requested)
                      <span class="badge badge-warning" style="margin-top:4px;">Diminta Diskon oleh Sales</span>
                    @endif
                  </td>
                  <td class="text-right tabular">
                    <div class="fw-500">{{ $item->quantity }} {{ strtoupper($item->unit) }}</div>
                    <div class="text-muted" style="font-size:12px;">@ Rp {{ number_format($item->unit_price, 0, ',', '.') }}</div>
                  </td>
                  <td>
                    @php
                      $unitLimit = $item->product?->limitPriceForUnit($item->unit);
                      $maxDiscPct = $item->product?->maxDiscountPercentForUnit($item->unit, (float) $item->unit_price);
                      $netUnitPrice = $item->quantity > 0 ? ((float) $item->subtotal / $item->quantity) : (float) $item->unit_price;
                    @endphp
                    @if ($order->order_status !== 'cancelled')
                      <form method="POST" action="{{ route('admin.orders.discount', [$order, $item]) }}" style="display:grid; gap:6px; max-width:210px;">
                        @csrf
                        <div style="display:flex; align-items:center; gap:6px;">
                          <label for="disc-{{ $item->id }}" class="sr-only">Persentase diskon {{ $item->product?->product_name ?? 'item' }}</label>
                          <input id="disc-{{ $item->id }}" type="number" name="discount_percentage" min="0" max="{{ $maxDiscPct !== null ? $maxDiscPct : 100 }}" step="0.5"
                            value="{{ rtrim(rtrim(number_format($item->discount_percentage, 2, '.', ''), '0'), '.') }}"
                            class="input tabular" style="width:76px; min-height:32px; padding:4px 8px;">
                          <button type="submit" class="btn btn-outline btn-sm">Simpan</button>
                        </div>
                        <input type="text" name="reason" maxlength="255" placeholder="Alasan perubahan (opsional)"
                          class="input" style="min-height:28px; padding:3px 8px; font-size:11.5px;">
                      </form>
                      @if ((float)$item->discount_amount > 0)
                        <div class="text-muted tabular" style="font-size:11.5px; margin-top:4px;">
                          Potongan Rp {{ number_format($item->discount_amount, 0, ',', '.') }}
                        </div>
                      @endif
                      @if ($unitLimit !== null)
                        <div class="text-muted tabular" style="font-size:11.5px; margin-top:3px;">
                          Limit: Rp {{ number_format($unitLimit, 0, ',', '.') }}/{{ strtoupper($item->unit) }}
                          @if ($maxDiscPct !== null)
                            (maks {{ $maxDiscPct }}%)
                          @endif
                        </div>
                        @if ($netUnitPrice + 0.01 < $unitLimit)
                          <span class="badge badge-danger" style="margin-top:4px;">Di bawah limit harga!</span>
                        @endif
                      @endif
                    @else
                      <span class="tabular">{{ $item->discount_percentage }}%</span>
                    @endif
                  </td>
                  <td class="text-right tabular fw-600" style="color:var(--text-primary);">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div style="display:grid; gap:6px; padding:14px 18px; border-top:1px solid var(--border-default); background:var(--surface-page);">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <span class="fw-600" style="color:var(--text-primary);">Total Nota Pesanan</span>
            <span class="font-display tabular fw-600" style="font-size:{{ $approvedDeduction > 0 ? '15px' : '19px' }}; color:{{ $approvedDeduction > 0 ? 'var(--text-primary)' : 'var(--accent-default)' }};">
              Rp {{ number_format($order->total_amount, 0, ',', '.') }}
            </span>
          </div>
          @if ($approvedDeduction > 0)
            <div style="display:flex; justify-content:space-between; align-items:center; font-size:13px;">
              <span style="color:var(--status-warning-text); font-weight:500;">Potongan Retur Disetujui</span>
              <span class="tabular fw-600" style="color:var(--status-warning-text);">
                - Rp {{ number_format($approvedDeduction, 0, ',', '.') }}
              </span>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; padding-top:6px; border-top:1px solid var(--border-default);">
              <span class="fw-600" style="color:var(--text-primary);">Tagihan Bersih Setelah Retur</span>
              <span class="font-display tabular fw-600" style="font-size:19px; color:var(--accent-default);">
                Rp {{ number_format($netTotal, 0, ',', '.') }}
              </span>
            </div>
          @endif
        </div>
      </section>

      @if ($order->discountLogs->isNotEmpty())
        <section class="card card-flush">
          <header class="card-header">
            <h2 class="card-title">Riwayat Perubahan Diskon</h2>
            <span class="badge tabular">{{ $order->discountLogs->count() }} log</span>
          </header>
          <div class="table-scroll" role="region" aria-label="Riwayat perubahan diskon" tabindex="0">
            <table class="data-table">
              <thead>
                <tr>
                  <th scope="col">Waktu &amp; Admin</th>
                  <th scope="col">Item</th>
                  <th scope="col" class="text-right">Perubahan Diskon</th>
                  <th scope="col" class="text-right">Total Nota</th>
                  <th scope="col">Catatan</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($order->discountLogs as $dlog)
                  <tr>
                    <td>
                      <div class="fw-600" style="color:var(--text-primary); font-size:12.5px;">{{ $dlog->user?->name ?? 'Admin' }}</div>
                      <div class="text-muted tabular" style="font-size:11.5px;">{{ $dlog->created_at?->format('d M Y, H:i') }}</div>
                    </td>
                    <td style="font-size:12.5px;">{{ $dlog->orderItem?->product?->product_name ?? 'Item' }}</td>
                    <td class="text-right tabular" style="font-size:12.5px;">
                      {{ rtrim(rtrim(number_format($dlog->old_discount_percentage, 2, '.', ''), '0'), '.') }}% &rarr;
                      <strong>{{ rtrim(rtrim(number_format($dlog->new_discount_percentage, 2, '.', ''), '0'), '.') }}%</strong>
                      @if ($dlog->limit_price !== null)
                        <div class="text-muted" style="font-size:11px;">Limit Rp {{ number_format($dlog->limit_price, 0, ',', '.') }}</div>
                      @endif
                    </td>
                    <td class="text-right tabular" style="font-size:12.5px;">
                      Rp {{ number_format($dlog->old_order_total, 0, ',', '.') }} &rarr;
                      <strong>Rp {{ number_format($dlog->new_order_total, 0, ',', '.') }}</strong>
                      @if ($dlog->overpayment_amount > 0.01)
                        <div style="font-size:11px; color:var(--status-warning-text); font-weight:600;">
                          Kelebihan Rp {{ number_format($dlog->overpayment_amount, 0, ',', '.') }}
                        </div>
                      @endif
                    </td>
                    <td class="text-muted" style="font-size:12px;">{{ $dlog->reason ?: '-' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </section>
      @endif

      @if ($order->returns->isNotEmpty() || $order->order_status !== 'cancelled')
        <section class="card card-flush">
          <header class="card-header">
            <h2 class="card-title">Riwayat Retur Nota Ini</h2>
            <div class="row-actions">
              @if ($pendingReturnsCount > 0)
                <span class="badge badge-warning tabular">{{ $pendingReturnsCount }} menunggu approval</span>
              @endif
              <a href="{{ route('admin.returns.index') }}" class="btn btn-outline btn-sm">Semua Retur</a>
            </div>
          </header>
          @if ($order->returns->isEmpty())
            <div style="padding:16px 18px; font-size:13px; color:var(--text-muted);">
              Belum ada pengajuan retur dari sales untuk nota ini.
            </div>
          @else
            <div class="table-scroll" role="region" aria-label="Riwayat retur nota" tabindex="0">
              <table class="data-table">
                <thead>
                  <tr>
                    <th scope="col">No. Retur</th>
                    <th scope="col">Jenis &amp; Penyelesaian</th>
                    <th scope="col" class="text-right">Nilai</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($order->returns as $ret)
                    <tr>
                      <td>
                        <div class="fw-600" style="color:var(--text-primary);">#{{ $ret->return_number }}</div>
                        <div class="text-muted tabular" style="font-size:11.5px;">{{ $ret->created_at->format('d M Y, H:i') }}</div>
                      </td>
                      <td>
                        <div class="prod-meta-row" style="margin-top:0;">
                          <span class="badge {{ $ret->return_type === 'delivery' ? 'badge-primary' : 'badge-warning' }}">{{ $ret->returnTypeLabel() }}</span>
                          <span class="badge">{{ $ret->resolutionLabel() }}</span>
                        </div>
                        <div class="text-muted" style="font-size:12px; margin-top:3px;">{{ $ret->reason }}</div>
                      </td>
                      <td class="text-right tabular fw-600" style="color:var(--text-primary);">Rp {{ number_format($ret->total_return_amount, 0, ',', '.') }}</td>
                      <td>
                        @if ($ret->status === 'approved')
                          <span class="badge badge-success">Disetujui</span>
                        @elseif ($ret->status === 'rejected')
                          <span class="badge badge-danger">Ditolak</span>
                        @else
                          <span class="badge badge-warning">Menunggu</span>
                        @endif
                      </td>
                      <td class="text-right">
                        <a href="{{ route('admin.returns.show', $ret) }}" class="btn btn-outline btn-sm">
                          {{ $ret->status === 'pending' ? 'Tinjau' : 'Detail' }}
                        </a>
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </section>
      @endif

      @if ($order->settlements->isNotEmpty())
        <section class="card card-flush">
          <header class="card-header">
            <h2 class="card-title">Pengajuan &amp; Riwayat Setoran</h2>
            @if ($pendingSettlementsCount > 0)
              <span class="badge badge-warning tabular">{{ $pendingSettlementsCount }} menunggu verifikasi</span>
            @endif
          </header>
          <div style="display:grid; gap:12px; padding:14px 18px;">
            @foreach ($order->settlements as $st)
              <div style="padding:12px; border:1px solid var(--border-default); border-radius:var(--radius-md); background:var(--surface-page);">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                  <div>
                    <span class="fw-600 tabular" style="color:var(--text-primary); font-size:14px;">Rp {{ number_format($st->amount, 0, ',', '.') }}</span>
                    <span class="badge" style="margin-left:4px;">{{ $st->methodLabel() }}</span>
                  </div>
                  @if ($st->status === 'approved')
                    <span class="badge badge-success">Terverifikasi</span>
                  @elseif ($st->status === 'rejected')
                    <span class="badge badge-danger">Ditolak</span>
                  @else
                    <span class="badge badge-warning">Menunggu Verifikasi</span>
                  @endif
                </div>
                <div class="text-muted tabular" style="font-size:12px; margin-top:4px;">
                  Oleh {{ $st->user?->name ?? 'User' }} &middot; {{ $st->created_at?->format('d M Y, H:i') }}
                  @if ($st->note)
                    &middot; {{ $st->note }}
                  @endif
                </div>
                @if ($st->admin_note)
                  <div style="font-size:12px; margin-top:4px; color:var(--text-primary);">
                    Catatan Admin: {{ $st->admin_note }}
                  </div>
                @endif
                @if ($st->resolvedProofUrl())
                  <div style="margin-top:8px;">
                    <img src="{{ $st->resolvedProofUrl() }}" alt="Bukti setoran {{ $st->id }}" class="proof-preview" style="max-height:220px;">
                  </div>
                @endif
                @if ($st->status === 'pending')
                  <div style="display:grid; gap:8px; margin-top:10px; padding-top:10px; border-top:1px solid var(--border-default);">
                    <form method="POST" action="{{ route('admin.orders.verify-settlement', [$order, $st]) }}" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                      @csrf
                      <input type="text" name="admin_note" class="input" style="flex:1; min-width:180px; min-height:34px;" placeholder="Catatan verifikasi (opsional)">
                      <button type="submit" class="btn btn-success btn-sm">Verifikasi Terima</button>
                    </form>
                    <form method="POST" action="{{ route('admin.orders.reject-settlement', [$order, $st]) }}" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                      @csrf
                      <input type="text" name="admin_note" class="input" style="flex:1; min-width:180px; min-height:34px;" required placeholder="Alasan penolakan (wajib)">
                      <button type="submit" class="btn btn-danger-soft btn-sm">Tolak Setoran</button>
                    </form>
                  </div>
                @endif
              </div>
            @endforeach
          </div>
        </section>
      @endif

      @if ($order->payment?->proof_of_transfer_url)
        @php
          $proofSrc = app(\App\Services\MediaStorageService::class)->resolveUrl($order->payment->proof_of_transfer_url);
        @endphp
        <section class="card">
          <h2 class="card-title" style="margin-bottom:12px;">Bukti Transfer Bank BRI</h2>
          <img src="{{ $proofSrc }}"
               alt="Bukti transfer Bank BRI untuk pesanan {{ $order->order_number }}"
               class="proof-preview">
        </section>
      @endif

      @if ($order->notes)
        <section class="card">
          <h2 class="card-title" style="margin-bottom:10px;">Catatan &amp; Riwayat Penagihan</h2>
          <pre style="margin:0; white-space:pre-wrap; font-family:inherit; font-size:13px; color:var(--text-body); line-height:1.6;">{{ $order->notes }}</pre>
        </section>
      @endif
    </div>

    <div style="display:flex; flex-direction:column; gap:16px;">
      <section class="card">
        <h2 class="card-title" style="margin-bottom:12px;">Status Proses Pesanan</h2>
        <form method="POST" action="{{ route('admin.orders.status', $order) }}">
          @csrf
          <div class="field">
            <label for="order_status">Tahap Pengiriman / Proses</label>
            <select id="order_status" name="order_status" class="select">
              <option value="approved" {{ $order->order_status === 'approved' ? 'selected' : '' }}>Disetujui (Auto-Approved)</option>
              <option value="processing" {{ $order->order_status === 'processing' ? 'selected' : '' }}>Sedang Diproses / Dikemas</option>
              <option value="completed" {{ $order->order_status === 'completed' ? 'selected' : '' }}>Selesai Dikirim</option>
              <option value="cancelled" {{ $order->order_status === 'cancelled' ? 'selected' : '' }}>Dibatalkan</option>
            </select>
          </div>
          <button type="submit" class="btn btn-primary btn-full">Perbarui Status Proses</button>
        </form>
      </section>

      @php
        $payment = $order->payment;
        $isPaid = $payment && $payment->payment_status === 'paid';
        $isSettledByReturn = $order->isSettledByReturn();
        $pct = $netTotal > 0 ? min(100, round(($paid / $netTotal) * 100)) : ($isPaid ? 100 : 0);
      @endphp
      <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
          <h2 class="card-title">Pembayaran &amp; Cicilan</h2>
          @if ($isSettledByReturn)
            <span class="badge badge-warning">Tertutup Retur</span>
          @elseif ($isPaid)
            <span class="badge badge-success">Lunas</span>
          @elseif ($isOverdue)
            <span class="badge badge-danger">Overdue</span>
          @elseif ($paid > 0)
            <span class="badge badge-warning">Cicilan</span>
          @else
            <span class="badge badge-primary">Belum Lunas</span>
          @endif
        </div>

        <div style="display:grid; gap:6px; font-size:13px; margin-bottom:12px;">
          <div style="display:flex; justify-content:space-between;">
            <span class="text-muted">Metode</span>
            <span class="fw-600">{{ strtoupper($payment?->payment_method ?? 'cash') }}</span>
          </div>
          @if ($payment?->due_date)
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Jatuh Tempo</span>
              <span class="fw-600 tabular" style="color:{{ $isOverdue ? 'var(--status-danger-text)' : 'inherit' }}">{{ $payment->due_date->format('d M Y') }}</span>
            </div>
          @endif
          @if ($approvedDeduction > 0)
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Potongan Retur</span>
              <span class="tabular fw-600" style="color:var(--status-warning-text);">- Rp {{ number_format($approvedDeduction, 0, ',', '.') }}</span>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Tagihan Bersih</span>
              <span class="tabular fw-600" style="color:var(--text-primary);">Rp {{ number_format($netTotal, 0, ',', '.') }}</span>
            </div>
          @endif
          <div style="display:flex; justify-content:space-between;">
            <span class="text-muted">Sudah Terbayar</span>
            <span class="tabular fw-600" style="color:var(--status-success-text);">Rp {{ number_format(($overpaymentAmount ?? 0) > 0.01 ? (float) ($payment?->paid_amount ?? $paid) : $paid, 0, ',', '.') }}</span>
          </div>
          <div style="display:flex; justify-content:space-between;">
            <span class="text-muted">Sisa Tagihan</span>
            <span class="tabular fw-600" style="color:{{ $remaining > 0 ? 'var(--status-danger-text)' : 'var(--status-success-text)' }};">Rp {{ number_format($remaining, 0, ',', '.') }}</span>
          </div>
          @if (($overpaymentAmount ?? 0) > 0.01)
            <div style="margin-top:6px; padding:8px 10px; border-radius:var(--radius-sm, 6px); background:var(--status-warning-bg, #FEF3C7); color:var(--status-warning-text, #92400E); font-size:12px; font-weight:600;">
              Kelebihan Bayar: Rp {{ number_format($overpaymentAmount, 0, ',', '.') }} (perlu pengembalian dana atau kredit toko).
            </div>
          @endif
        </div>

        <div class="progress-track" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progres pelunasan {{ $pct }} persen" style="margin-bottom:16px;">
          <div class="progress-fill" style="width: {{ $pct }}%;"></div>
        </div>

        @if (!$isPaid && $order->order_status !== 'cancelled' && $remaining > 0)
          <form method="POST" action="{{ route('admin.orders.record-payment', $order) }}">
            @csrf
            <div class="field">
              <label for="paid_amount">Nominal Diterima / Verifikasi (Rp)</label>
              <div class="input-prefix-wrap">
                <span class="input-prefix">Rp</span>
                <input id="paid_amount" name="paid_amount" type="text" inputmode="numeric" data-rupiah class="input tabular"
                  value="{{ number_format($remaining, 0, ',', '.') }}" required>
              </div>
              <span class="help-text">Biarkan penuh untuk melunasi, atau ubah untuk mencatat cicilan.</span>
            </div>

            <div class="field">
              <label for="settlement_method">Metode Diterima</label>
              <select id="settlement_method" name="settlement_method" class="select">
                <option value="transfer" {{ ($payment?->payment_method ?? '') === 'transfer' ? 'selected' : '' }}>Transfer Bank BRI</option>
                <option value="cash" {{ ($payment?->payment_method ?? '') !== 'transfer' ? 'selected' : '' }}>Tunai (Cash)</option>
              </select>
            </div>

            <div class="field">
              <label for="settlement_note">Catatan Verifikasi (Opsional)</label>
              <input id="settlement_note" name="settlement_note" type="text" class="input" placeholder="contoh: Mutasi BRI sesuai">
            </div>

            <button type="submit" class="btn btn-success btn-full">Catat / Verifikasi Pembayaran</button>
          </form>
        @endif
      </section>

      <section class="card">
        <h2 class="card-title" style="margin-bottom:8px;">Informasi Toko</h2>
        <div class="fw-600" style="color:var(--text-primary);">{{ $order->store?->store_name ?? '-' }}</div>
        <div class="meta-stack" style="margin-top:6px; font-size:12.5px;">
          <span>PIC: {{ $order->store?->owner_name ?? '-' }}</span>
          <span class="tabular">{{ $order->store?->phone_number ?? '-' }}</span>
        </div>
        <div class="text-muted" style="font-size:12.5px; margin-top:6px;">
          {{ $order->store?->address ?? '-' }}
        </div>
      </section>
    </div>
  </div>
@endsection
