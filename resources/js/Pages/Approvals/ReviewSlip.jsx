import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdPageHeader } from '@/components/ui/SdComponents';

export default function ReviewSlip({ slip }) {
  const [panelMode, setPanelMode] = useState(null); // null | 'part' | 'reject'
  const [partChoice, setPartChoice] = useState('half');
  const [customApprove, setCustomApprove] = useState('');
  const [reason, setReason] = useState('');
  const [processing, setProcessing] = useState(false);

  const remaining = Number(slip.remaining_undecided_weight || 0) > 0
    ? Number(slip.remaining_undecided_weight)
    : Number(slip.held_weight || 0);

  const net = Number(slip.net_weight || 0);
  const approved = Number(slip.approved_weight || 0);
  const held = Number(slip.held_weight || 0);
  const rejected = Number(slip.rejected_weight || 0);

  const previewApproveAmount = (() => {
    if (panelMode === 'reject') return 0;
    if (panelMode === 'part') {
      if (partChoice === 'full') return remaining;
      if (partChoice === 'half') return Number((remaining / 2).toFixed(3));
      return Number(customApprove || 0);
    }
    return remaining;
  })();

  const submitDecision = (payload) => {
    router.post(`/approvals/slips/${slip.id}/decide`, payload, {
      preserveScroll: true,
      onStart: () => setProcessing(true),
      onFinish: () => setProcessing(false),
    });
  };

  const handleApproveAll = () => {
    submitDecision({ action: 'approve' });
  };

  const handleSemiApprove = (e) => {
    e.preventDefault();
    if (held > 0 && Number(slip.remaining_undecided_weight) <= 0) {
      const approveVal = partChoice === 'full'
        ? remaining
        : partChoice === 'half'
          ? Number((remaining / 2).toFixed(3))
          : Number(customApprove || 0);
      submitDecision({
        action: 'resolve_held',
        approve_weight: approveVal,
        reject_weight: Number(Math.max(0, remaining - approveVal).toFixed(3)),
        reason,
      });
      return;
    }

    submitDecision({
      action: 'semi_approve',
      mode: partChoice,
      approve_weight: partChoice === 'custom' ? Number(customApprove || 0) : undefined,
      reason,
    });
  };

  const handleReject = (e) => {
    e.preventDefault();
    submitDecision({
      action: 'reject',
      reason,
    });
  };

  const approvedPct = net > 0 ? Math.min(100, (approved / net) * 100) : 0;
  const heldPct = net > 0 ? Math.min(100, (held / net) * 100) : 0;
  const rejectedPct = net > 0 ? Math.min(100, (rejected / net) * 100) : 0;
  const canApproveFull = slip.can_approve_full ?? true;
  const canApprovePart = slip.can_approve_part ?? true;
  const canReject = slip.can_reject ?? true;
  const hasAnyAction = canApproveFull || canApprovePart || canReject;

  return (
    <AppShell breadcrumb="APPROVALS / APPROVAL INBOX">
      <Head title={`Slip #${slip.slip_number}`} />
      <SdPageHeader
        title={`Slip #${slip.slip_number}`}
        tag={slip.status_label}
        subtitle="Check the slip, then decide."
      />

      <Link
        href="/approvals"
        className="sd-btn mb-5 flex w-full items-center justify-center bg-white py-2.5 text-xs font-bold text-[#111916]"
      >
        ← BACK TO APPROVAL INBOX
      </Link>

      <div className="grid gap-6 lg:grid-cols-12">
        {/* Left Details & Weights */}
        <div className="space-y-4 lg:col-span-7">
          <SdCard className="space-y-1 font-mono text-sm">
            <div className="font-bold text-[#111916]">{slip.product_label}</div>
            <div className="text-[#4B5E56]">
              {slip.house_name} · weighed by {slip.creator_name}
            </div>
            <div className="text-[#4B5E56]">
              Received from {slip.supplier_name}
              {slip.vehicle_number ? ` · vehicle ${slip.vehicle_number}` : ''}
            </div>
            <div className="text-[#4B5E56]">{slip.created_at_label}</div>
          </SdCard>

          <div className="grid gap-3 sm:grid-cols-3">
            <SdCard className="p-4">
              <div className="font-mono text-xs font-bold uppercase text-[#4B5E56]">GROSS</div>
              <div className="mt-1 font-mono text-2xl font-extrabold text-[#111916]">
                {Number(slip.gross_weight).toFixed(1)} kg
              </div>
            </SdCard>
            <SdCard className="p-4">
              <div className="font-mono text-xs font-bold uppercase text-[#4B5E56]">TARE</div>
              <div className="mt-1 font-mono text-2xl font-extrabold text-[#111916]">
                {Number(slip.tare_weight).toFixed(1)} kg
              </div>
            </SdCard>
            <SdCard className="p-4">
              <div className="font-mono text-xs font-bold uppercase text-[#4B5E56]">NET</div>
              <div className="mt-1 font-mono text-2xl font-extrabold text-[#2B6CB0]">
                {Number(slip.net_weight).toFixed(1)} kg
              </div>
            </SdCard>
          </div>

          <SdCard>
            <div className="font-mono text-xs font-bold uppercase tracking-wider text-[#111916]">
              WEIGHT CHECK
            </div>
            <div className="mt-3 flex h-4 w-full overflow-hidden rounded-full border-2 border-[#111916] bg-[#EFECE5]">
              {approvedPct > 0 && (
                <div style={{ width: `${approvedPct}%` }} className="bg-[#4FD18B]" />
              )}
              {heldPct > 0 && (
                <div style={{ width: `${heldPct}%` }} className="bg-[#F9AF17]" />
              )}
              {rejectedPct > 0 && (
                <div style={{ width: `${rejectedPct}%` }} className="bg-[#E12D4B]" />
              )}
            </div>
            <p className="mt-3 font-mono text-xs text-[#4B5E56]">
              Approved {approved} · On hold {held} · Rejected {rejected}. Still to decide: {remaining.toFixed(1)} kg
            </p>
          </SdCard>
        </div>

        {/* Right Decision Panel */}
        <div className="lg:col-span-5">
          <SdCard className="space-y-4">
            <h2 className="text-xl font-extrabold text-[#111916]">What do you want to do?</h2>

            {slip.is_creator ? (
              <SdBadge tone="blush" className="w-full justify-center py-2">
                You created this slip and cannot approve or reject it.
              </SdBadge>
            ) : !slip.can_decide ? (
              <SdBadge tone="mint" className="w-full justify-center py-2">
                All weight on this slip has been decided.
              </SdBadge>
            ) : !hasAnyAction ? (
              <SdBadge tone="blush" className="w-full justify-center py-2">
                You do not have permission to decide this slip.
              </SdBadge>
            ) : (
              <>
                {canApproveFull && (
                  <SdButton
                    type="button"
                    variant="emerald"
                    size="lg"
                    disabled={processing}
                    onClick={handleApproveAll}
                    className="w-full"
                  >
                    APPROVE (ALL {remaining.toFixed(1)} KG)
                  </SdButton>
                )}

                {canApprovePart && (
                  <SdButton
                    type="button"
                    variant="saffron"
                    size="lg"
                    disabled={processing}
                    onClick={() => setPanelMode((prev) => (prev === 'part' ? null : 'part'))}
                    className="w-full"
                  >
                    APPROVE PART
                  </SdButton>
                )}

                {canApprovePart && panelMode === 'part' && (
                  <form onSubmit={handleSemiApprove} className="space-y-3 rounded-xl border-2 border-[#111916] bg-[#FFFDF7] p-4">
                    <div className="flex flex-wrap gap-2">
                      {[
                        { id: 'full', label: 'Full' },
                        { id: 'half', label: 'Half' },
                        { id: 'custom', label: 'Custom' },
                      ].map((opt) => (
                        <button
                          key={opt.id}
                          type="button"
                          onClick={() => setPartChoice(opt.id)}
                          className={`rounded-full border-2 border-[#111916] px-3 py-1 text-xs font-bold ${
                            partChoice === opt.id ? 'bg-[#111916] text-white' : 'bg-white text-[#111916]'
                          }`}
                        >
                          {opt.label}
                        </button>
                      ))}
                    </div>

                    {partChoice === 'custom' && (
                      <input
                        type="number"
                        step="0.001"
                        min="0.001"
                        max={remaining}
                        value={customApprove}
                        onChange={(e) => setCustomApprove(e.target.value)}
                        placeholder={`Weight to approve (max ${remaining})`}
                        className="w-full rounded-xl border-2 border-[#111916] bg-white px-3 py-2 font-mono text-xs"
                        required
                      />
                    )}

                    <input
                      type="text"
                      value={reason}
                      onChange={(e) => setReason(e.target.value)}
                      placeholder="Reason / hold note (optional)"
                      className="w-full rounded-xl border-2 border-[#111916] bg-white px-3 py-2 font-mono text-xs"
                    />

                    <SdButton type="submit" variant="saffron" size="sm" disabled={processing} className="w-full">
                      CONFIRM SEMI-APPROVE ({previewApproveAmount.toFixed(1)} KG)
                    </SdButton>
                  </form>
                )}

                {canReject && (
                  <SdButton
                    type="button"
                    variant="crimson"
                    size="lg"
                    disabled={processing}
                    onClick={() => setPanelMode((prev) => (prev === 'reject' ? null : 'reject'))}
                    className="w-full"
                  >
                    REJECT
                  </SdButton>
                )}

                {canReject && panelMode === 'reject' && (
                  <form onSubmit={handleReject} className="space-y-3 rounded-xl border-2 border-[#111916] bg-[#FFF5F7] p-4">
                    <textarea
                      rows={3}
                      value={reason}
                      onChange={(e) => setReason(e.target.value)}
                      placeholder="Reason for rejection (required)"
                      className="w-full rounded-xl border-2 border-[#111916] bg-white p-3 font-mono text-xs"
                      required
                    />
                    <SdButton type="submit" variant="crimson" size="sm" disabled={processing} className="w-full">
                      CONFIRM REJECT
                    </SdButton>
                  </form>
                )}

                <p className="font-mono text-xs text-[#4B5E56]">
                  Approve: Raw stock at {slip.house_name} will go up by {previewApproveAmount.toFixed(1)} kg.
                </p>
              </>
            )}
          </SdCard>
        </div>
      </div>
    </AppShell>
  );
}
