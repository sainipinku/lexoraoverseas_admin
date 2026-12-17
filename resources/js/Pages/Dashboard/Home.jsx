import React, { useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { GsapTextWrapper, SdBadge, SdButton, SdCard, SdPageHeader, SdStatCard } from '@/components/ui/SdComponents';
import { useGsapMotion } from '@/hooks/useGsapMotion';
import { formatKg } from '@/lib/utils';

export default function Home({
  metrics = {},
  waitingForYou = [],
  houseStock = [],
  latestActivity = [],
  searchError = null,
}) {
  const homeRef = useRef(null);
  const [slipQuery, setSlipQuery] = useState('');
  const [scanResult, setScanResult] = useState(null);
  const [scanError, setScanError] = useState(null);
  const [scanning, setScanning] = useState(false);
  const authUser = usePage().props?.auth?.user;
  const isSuperAdmin = authUser?.role === 'super_admin';
  const perms = authUser?.permissions;
  const canApprovals = !perms ? true : (isSuperAdmin || Boolean(perms.approve_slips || perms.approve_part));
  const canScan = !perms ? true : (isSuperAdmin || Boolean(perms.scan_lookup));
  const canRawStock = !perms ? true : (isSuperAdmin || Boolean(perms.see_raw_stock || perms.manage_raw_stock));

  useGsapMotion(homeRef);

  const handleFindSlip = async (e) => {
    e.preventDefault();
    const q = slipQuery.trim();
    if (!q) return;

    if (!canScan) {
      router.get('/', { find_slip: q });
      return;
    }

    setScanning(true);
    setScanError(null);
    try {
      const response = await fetch(`/scan/lookup?q=${encodeURIComponent(q)}`, {
        headers: { Accept: 'application/json' },
      });
      const data = await response.json();
      if (!response.ok || data?.type === 'not_found') {
        setScanResult(null);
        setScanError(data?.message || `No matching product, SKU, slip, cutting task, batch or memo found for "${q}".`);
      } else {
        setScanResult(data);
      }
    } catch {
      setScanError('Scan lookup failed. Please try again.');
    } finally {
      setScanning(false);
    }
  };

  return (
    <AppShell breadcrumb="START / HOME">
      <Head title="Home" />
      <div ref={homeRef}>
        <SdPageHeader
          title={(
            <span className="inline-flex items-center gap-3">
              <span
                data-gsap="float-logo"
                className="inline-flex h-11 w-11 shrink-0 overflow-hidden rounded-xl border-2 border-[#111916] bg-white shadow-[0_3px_0_#111916]"
              >
                <img
                  src="/Images/Logo.jpeg"
                  alt="Lexora Overseas Logo"
                  className="h-full w-full object-cover"
                />
              </span>
              <GsapTextWrapper as="span" float>
                <span>Home</span>
              </GsapTextWrapper>
            </span>
          )}
          tag="All houses"
          subtitle={(
            <GsapTextWrapper as="span">
              <span>Today at a glance.</span>
            </GsapTextWrapper>
          )}
        />

        {/* Scan / Identifier Lookup Search Bar */}
        {(canScan || canApprovals) && (
          <form
            onSubmit={handleFindSlip}
            data-gsap="card-rise"
            className="sd-card mb-6 flex flex-wrap items-center gap-3 bg-[#FFF8E6] p-3.5"
          >
            <span className="px-2 font-mono text-xs font-extrabold tracking-wider text-[#111916]">
              {canScan ? 'SCAN OR FIND CODE' : 'FIND A SLIP'}
            </span>
            <input
              type="text"
              value={slipQuery}
              onChange={(e) => setSlipQuery(e.target.value)}
              placeholder={canScan ? 'Scan or type product code, SKU, slip #, CUT-#, batch or memo...' : 'Type or scan slip number'}
              className="flex-1 rounded-full border-2 border-[#111916] bg-white px-4 py-2 font-mono text-sm text-[#111916] focus:outline-none focus:ring-2 focus:ring-[#F9AF17]"
            />
            <SdButton type="submit" variant="emerald" size="md" disabled={scanning}>
              {scanning ? 'SCANNING...' : 'FIND'}
            </SdButton>
            {scanResult && (
              <SdButton type="button" variant="white" size="sm" onClick={() => { setScanResult(null); setScanError(null); }}>
                CLEAR
              </SdButton>
            )}
          </form>
        )}
        {(scanError || searchError) && (
          <p className="mb-4 font-mono text-xs font-semibold text-[#D92D4B]">{scanError || searchError}</p>
        )}

        {scanResult && (
          <SdCard className="mb-6 border-2 border-[#143A2E] bg-[#FFFDF8]">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[#E8E2D7] pb-3">
              <div>
                <div className="flex flex-wrap items-center gap-2">
                  <SdBadge tone="saffron">{String(scanResult.type).toUpperCase().replace('_', ' ')}</SdBadge>
                  {scanResult.product?.product_stage_label && (
                    <SdBadge tone="neutral">{scanResult.product.product_stage_label}</SdBadge>
                  )}
                </div>
                <h2 className="mt-1.5 text-lg font-extrabold text-[#111916]">
                  {scanResult.product
                    ? `${scanResult.product.name} (${scanResult.product.code})`
                    : scanResult.slip
                      ? `Slip #${scanResult.slip.slip_number}`
                      : scanResult.cutting_task
                        ? `${scanResult.cutting_task.task_number} · ${scanResult.cutting_task.machine_name || ''}`
                        : scanResult.transfer
                          ? `${scanResult.transfer.memo_number}`
                          : scanResult.receipt
                            ? `${scanResult.receipt.receipt_number}`
                            : scanResult.mix_batch?.batch_number}
                </h2>
              </div>
              {scanResult.redirect_url && (
                <Link href={scanResult.redirect_url}>
                  <SdButton variant="saffron" size="sm">OPEN RECORD</SdButton>
                </Link>
              )}
            </div>

            {scanResult.product && (
              <div className="mt-3 grid gap-4 md:grid-cols-2">
                <div>
                  <p className="font-mono text-[11px] font-bold uppercase text-[#5E6E66]">Details & Costing</p>
                  <p className="mt-1 font-mono text-xs text-[#111916]">
                    Cost Rate: <strong>{Number(scanResult.matched_colour?.cost_rate ?? scanResult.product.cost_rate ?? 0).toFixed(2)}</strong>
                    {scanResult.matched_colour?.sku_code ? ` · SKU: ${scanResult.matched_colour.sku_code}` : ''}
                  </p>
                  {scanResult.components?.length > 0 && (
                    <div className="mt-2">
                      <p className="font-mono text-[11px] font-bold uppercase text-[#5E6E66]">Component Requirements (BOM)</p>
                      <ul className="mt-1 space-y-1 font-mono text-xs text-[#111916]">
                        {scanResult.components.map((c, idx) => (
                          <li key={idx}>• {c.component_name} ({c.required_weight > 0 ? `${c.required_weight} kg` : `${c.required_qty} qty`})</li>
                        ))}
                      </ul>
                    </div>
                  )}
                </div>
                <div>
                  <p className="font-mono text-[11px] font-bold uppercase text-[#5E6E66]">Stock Breakdown by Location & Bucket</p>
                  {scanResult.stock_rows?.length > 0 ? (
                    <ul className="mt-1 space-y-1 font-mono text-xs text-[#111916]">
                      {scanResult.stock_rows.map((row, idx) => (
                        <li key={idx} className="flex justify-between gap-2">
                          <span>{row.house_name} · {row.department_name || 'Bottom Floor'} · {row.location_name || 'Main Floor'} ({row.stock_bucket_label || row.stock_bucket})</span>
                          <strong>{formatKg(row.weight)}</strong>
                        </li>
                      ))}
                    </ul>
                  ) : (
                    <p className="mt-1 font-mono text-xs text-[#5E6E66]">No live stock on floor.</p>
                  )}
                </div>
              </div>
            )}

            {!scanResult.product && (
              <div className="mt-3 font-mono text-xs text-[#111916]">
                {scanResult.slip && (
                  <p>{scanResult.slip.product_label} · {scanResult.slip.house_name} · {formatKg(scanResult.slip.net_weight)} ({scanResult.slip.status_label})</p>
                )}
                {scanResult.cutting_task && (
                  <p>{scanResult.cutting_task.house_name} · Output {formatKg(scanResult.cutting_task.output_weight)} · Wastage {formatKg(scanResult.cutting_task.wastage_weight)} ({scanResult.cutting_task.status_label})</p>
                )}
                {scanResult.transfer && (
                  <p>Memo {scanResult.transfer.memo_number} · {formatKg(scanResult.transfer.weight)} ({scanResult.transfer.status_label})</p>
                )}
                {scanResult.receipt && (
                  <p>{scanResult.receipt.receipt_number} · {scanResult.receipt.house_name}</p>
                )}
                {scanResult.mix_batch && (
                  <p>{scanResult.mix_batch.batch_number} · {scanResult.mix_batch.house_name} · Output {formatKg(scanResult.mix_batch.output_weight)}</p>
                )}
              </div>
            )}
          </SdCard>
        )}

        {/* 4 KPI Stat Cards */}
        <div data-gsap="card-rise" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <SdStatCard
            label="WAITING FOR APPROVAL"
            value={metrics.waiting_for_approval ?? 0}
            valueColor="text-[#D92D4B]"
            subtext={metrics.oldest_days ? `Oldest: ${metrics.oldest_days} days` : 'Inbox clear'}
          />
          <SdStatCard
            label="SLIPS TODAY"
            value={metrics.slips_today_count ?? 0}
            valueColor="text-[#2B6CB0]"
            subtext={formatKg(metrics.slips_today_weight ?? 0)}
          />
          <SdStatCard
            label="RAW STOCK"
            value={formatKg(metrics.raw_stock_weight ?? 0, 0)}
            valueColor="text-[#168351]"
            subtext="Approved weight"
          />
          <SdStatCard
            label="IN TRANSIT"
            value={metrics.in_transit ?? 0}
            valueColor="text-[#5B3CC4]"
            subtext="Waiting for house TL"
          />
        </div>

        {/* 3 Bottom Summary Cards */}
        <div data-gsap="card-rise" className="mt-6 grid gap-5 lg:grid-cols-3">
          <SdCard lift>
            <h2 className="text-lg font-extrabold text-[#111916]">Waiting for you</h2>
            <div className="mt-3 space-y-2.5 font-mono text-xs text-[#111916]">
              {waitingForYou.length === 0 ? (
                <p className="text-[#4B5E56]">No slips waiting for review.</p>
              ) : (
                waitingForYou.map((item) => (
                  canApprovals ? (
                    <Link
                      key={item.id}
                      href={`/approvals/slips/${item.id}`}
                      className="block rounded-lg px-2 py-1 hover:bg-[#FAF7F0]"
                    >
                      #{item.slip_number} {item.product_name} {item.weight} kg · {item.days} days
                    </Link>
                  ) : (
                    <div key={item.id} className="rounded-lg px-2 py-1">
                      #{item.slip_number} {item.product_name} {item.weight} kg · {item.days} days
                    </div>
                  )
                ))
              )}
            </div>
            {canApprovals && (
              <Link
                href="/approvals"
                className="mt-4 inline-block font-mono text-xs font-bold text-[#111916] underline decoration-2 underline-offset-4"
              >
                See all in Approval Inbox
              </Link>
            )}
          </SdCard>

          <SdCard lift>
            <h2 className="text-lg font-extrabold text-[#111916]">Raw stock by house</h2>
            <div className="mt-3 space-y-2.5 font-mono text-xs text-[#111916]">
              {houseStock.map((house) => (
                <div key={house.id} className="flex items-center justify-between">
                  <span>{house.name}</span>
                  <span className="font-bold">{formatKg(house.total_weight, 1)}</span>
                </div>
              ))}
            </div>
            {canRawStock && (
              <Link
                href="/stock/raw"
                className="mt-4 inline-block font-mono text-xs font-bold text-[#111916] underline decoration-2 underline-offset-4"
              >
                See Raw Stock
              </Link>
            )}
          </SdCard>

          <SdCard lift>
            <h2 className="text-lg font-extrabold text-[#111916]">Latest activity</h2>
            <div className="mt-3 space-y-2.5 font-mono text-xs text-[#111916]">
              {latestActivity.length === 0 ? (
                <p className="text-[#4B5E56]">No activity logged yet.</p>
              ) : (
                latestActivity.map((log) => (
                  <div key={log.id} className="truncate" title={log.summary}>
                    {log.summary}
                  </div>
                ))
              )}
            </div>
            <Link
              href="/history"
              className="mt-4 inline-block font-mono text-xs font-bold text-[#111916] underline decoration-2 underline-offset-4"
            >
              See Who Did What
            </Link>
          </SdCard>
        </div>
      </div>
    </AppShell>
  );
}
