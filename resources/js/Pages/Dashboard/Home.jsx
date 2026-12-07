import React, { useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { GsapTextWrapper, SdButton, SdCard, SdPageHeader, SdStatCard } from '@/components/ui/SdComponents';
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

  useGsapMotion(homeRef);

  const handleFindSlip = (e) => {
    e.preventDefault();
    if (!slipQuery.trim()) return;
    router.get('/', { find_slip: slipQuery.trim() });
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

        {/* Find a Slip Search Bar */}
        <form
          onSubmit={handleFindSlip}
          data-gsap="card-rise"
          className="sd-card mb-6 flex flex-wrap items-center gap-3 bg-[#FFF8E6] p-3.5"
        >
          <span className="px-2 font-mono text-xs font-extrabold tracking-wider text-[#111916]">
            FIND A SLIP
          </span>
          <input
            type="text"
            value={slipQuery}
            onChange={(e) => setSlipQuery(e.target.value)}
            placeholder="Type or scan slip number"
            className="flex-1 rounded-full border-2 border-[#111916] bg-white px-4 py-2 font-mono text-sm text-[#111916] focus:outline-none focus:ring-2 focus:ring-[#F9AF17]"
          />
          <SdButton type="submit" variant="emerald" size="md">
            FIND
          </SdButton>
        </form>
        {searchError && (
          <p className="mb-4 font-mono text-xs font-semibold text-[#D92D4B]">{searchError}</p>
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
                  <Link
                    key={item.id}
                    href={`/approvals/slips/${item.id}`}
                    className="block rounded-lg px-2 py-1 hover:bg-[#FAF7F0]"
                  >
                    #{item.slip_number} {item.product_name} {item.weight} kg · {item.days} days
                  </Link>
                ))
              )}
            </div>
            <Link
              href="/approvals"
              className="mt-4 inline-block font-mono text-xs font-bold text-[#111916] underline decoration-2 underline-offset-4"
            >
              See all in Approval Inbox
            </Link>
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
            <Link
              href="/stock/raw"
              className="mt-4 inline-block font-mono text-xs font-bold text-[#111916] underline decoration-2 underline-offset-4"
            >
              See Raw Stock
            </Link>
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
