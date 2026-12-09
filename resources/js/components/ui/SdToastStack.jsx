import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import gsap from 'gsap';
import { AlertCircle, AlertTriangle, CheckCircle2, Info } from 'lucide-react';
import {
  extractServerNotifications,
  subscribeNotifications,
} from '@/lib/notifications';
import { cn } from '@/lib/utils';

const TONE_STYLES = {
  success: {
    card: 'bg-[#DCF8E9] text-[#145335]',
    iconWrap: 'bg-[#1F9D67] text-white',
    bar: 'bg-[#1F9D67]',
    label: 'Success',
    Icon: CheckCircle2,
  },
  error: {
    card: 'bg-[#FDE4E8] text-[#8F1D33]',
    iconWrap: 'bg-[#D92D4B] text-white',
    bar: 'bg-[#D92D4B]',
    label: 'Error',
    Icon: AlertCircle,
  },
  warning: {
    card: 'bg-[#FFF3D6] text-[#6B4600]',
    iconWrap: 'bg-[#F9AF17] text-[#111916]',
    bar: 'bg-[#D98200]',
    label: 'Notice',
    Icon: AlertTriangle,
  },
  info: {
    card: 'bg-[#EEF2FF] text-[#1E3A8A]',
    iconWrap: 'bg-[#143A2E] text-white',
    bar: 'bg-[#143A2E]',
    label: 'Info',
    Icon: Info,
  },
};

function prefersReducedMotion() {
  return (
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches
  );
}

function SdToastItem({ toast, durationMs = 6000, onDismiss }) {
  const [phase, setPhase] = useState('visible');
  const [paused, setPaused] = useState(false);

  const cardRef = useRef(null);
  const progressRef = useRef(null);
  const timelineRef = useRef(null);
  const remainingRef = useRef(durationMs);
  const startedAtRef = useRef(null);
  const closeTimerRef = useRef(null);
  const removeTimerRef = useRef(null);
  const closingStartedRef = useRef(false);

  const beginClose = useCallback(() => {
    if (closingStartedRef.current) return;
    closingStartedRef.current = true;
    clearTimeout(closeTimerRef.current);
    timelineRef.current?.kill();
    setPhase('closing');

    removeTimerRef.current = setTimeout(() => {
      onDismiss(toast.id);
    }, 320);
  }, [onDismiss, toast.id]);

  // Entrance & second-by-second GSAP countdown/dimming timeline
  useEffect(() => {
    const card = cardRef.current;
    if (!card || prefersReducedMotion()) {
      return undefined;
    }

    const durationSec = Math.max(1, durationMs / 1000);
    const fadeWindow = Math.max(0.5, durationSec - 0.36);
    const step = fadeWindow / 5;

    const ctx = gsap.context(() => {
      gsap.fromTo(
        card,
        { x: 84, opacity: 0, scale: 0.96 },
        { x: 0, opacity: 1, scale: 1, duration: 0.36, ease: 'power3.out' }
      );

      const tl = gsap.timeline({ delay: 0.36 });
      tl.to(
        card,
        {
          keyframes: [
            { opacity: 0.92, duration: step },
            { opacity: 0.82, duration: step },
            { opacity: 0.7, duration: step },
            { opacity: 0.56, duration: step },
            { opacity: 0.4, duration: step },
          ],
          ease: 'none',
        },
        0
      );

      if (progressRef.current) {
        tl.fromTo(
          progressRef.current,
          { scaleX: 1 },
          { scaleX: 0, duration: Math.max(0.5, durationSec - 0.36), ease: 'none' },
          0
        );
      }

      timelineRef.current = tl;
    }, card);

    return () => {
      ctx.revert();
      timelineRef.current = null;
    };
  }, [toast.id, durationMs]);

  // Upward glide dismissal via GSAP when closing
  useEffect(() => {
    if (phase !== 'closing' || !cardRef.current || prefersReducedMotion()) {
      return;
    }

    gsap.to(cardRef.current, {
      y: -28,
      opacity: 0,
      scale: 0.97,
      duration: 0.3,
      ease: 'power2.in',
    });
  }, [phase]);

  // Auto-dismiss countdown synchronized with hover pause/resume
  useEffect(() => {
    if (phase !== 'visible' || paused || !durationMs || durationMs <= 0) {
      return undefined;
    }

    startedAtRef.current = Date.now();
    closeTimerRef.current = setTimeout(() => {
      remainingRef.current = 0;
      beginClose();
    }, remainingRef.current);

    return () => {
      clearTimeout(closeTimerRef.current);
      if (startedAtRef.current !== null && !closingStartedRef.current) {
        const elapsed = Date.now() - startedAtRef.current;
        remainingRef.current = Math.max(0, remainingRef.current - elapsed);
      }
    };
  }, [phase, paused, durationMs, beginClose]);

  useEffect(() => () => {
    clearTimeout(closeTimerRef.current);
    clearTimeout(removeTimerRef.current);
  }, []);

  const handleMouseEnter = () => {
    if (phase !== 'visible') return;
    setPaused(true);
    timelineRef.current?.pause();
    if (cardRef.current && !prefersReducedMotion()) {
      gsap.to(cardRef.current, { opacity: 1, duration: 0.16, ease: 'power1.out' });
    }
  };

  const handleMouseLeave = () => {
    if (phase !== 'visible') return;
    setPaused(false);
    timelineRef.current?.resume();
  };

  const tone = TONE_STYLES[toast.type] || TONE_STYLES.error;
  const Icon = tone.Icon;

  return (
    <div
      ref={cardRef}
      role="alert"
      data-alert-phase={phase}
      onMouseEnter={handleMouseEnter}
      onMouseLeave={handleMouseLeave}
      className={cn(
        'pointer-events-auto relative overflow-hidden rounded-xl border-2 border-[#111916] shadow-[0_4px_0_#111916]',
        tone.card,
        phase === 'closing' ? 'pointer-events-none opacity-0' : ''
      )}
    >
      <div className="flex items-start gap-2.5 px-3.5 py-3">
        <span
          aria-hidden="true"
          className={cn(
            'mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg border-[1.5px] border-[#111916]',
            tone.iconWrap
          )}
        >
          <Icon className="h-3.5 w-3.5" />
        </span>

        <div className="min-w-0 flex-1">
          <div className="font-mono text-[10px] font-bold uppercase tracking-wider opacity-75">
            {tone.label}
          </div>
          <p className="mt-0.5 text-xs font-semibold leading-snug break-words">
            {toast.message}
          </p>
        </div>

        <button
          type="button"
          aria-label="Close notice"
          onClick={beginClose}
          className="shrink-0 rounded-full border border-[#111916]/35 bg-white/80 px-2.5 py-0.5 font-mono text-[10px] font-bold uppercase text-[#111916] hover:bg-white"
        >
          CLOSE
        </button>
      </div>

      <div
        data-toast-progress=""
        ref={progressRef}
        className={cn('h-1 w-full origin-left', tone.bar)}
      />
    </div>
  );
}

export function SdToastStack({
  pageProps = null,
  serverNotifications = null,
  durationMs = 6000,
  maxVisible = 5,
}) {
  const [toasts, setToasts] = useState([]);
  const seenIdsRef = useRef(new Set());

  const incoming = useMemo(() => {
    if (Array.isArray(serverNotifications)) {
      return serverNotifications.map((item, index) => ({
        id: item.id || `direct-${index}-${item.message}`,
        type: item.type || 'info',
        message: item.message,
        isFallback: false,
      }));
    }
    return extractServerNotifications(pageProps);
  }, [pageProps, serverNotifications]);

  // Reset synthetic fallback signatures once the current fallback error/flash clears
  useEffect(() => {
    const hasFallback = incoming.some((item) => item.isFallback);
    if (!hasFallback) {
      for (const id of Array.from(seenIdsRef.current)) {
        if (String(id).startsWith('fallback:')) {
          seenIdsRef.current.delete(id);
        }
      }
    }

    const fresh = incoming.filter((item) => {
      if (!item?.message || seenIdsRef.current.has(item.id)) {
        return false;
      }
      seenIdsRef.current.add(item.id);
      return true;
    });

    if (fresh.length > 0) {
      setToasts((prev) => [...prev, ...fresh].slice(-maxVisible));
    }
  }, [incoming, maxVisible]);

  // Listen for imperative frontend notifySuccess / notifyError calls
  useEffect(() => {
    return subscribeNotifications((item) => {
      if (!item?.message || seenIdsRef.current.has(item.id)) return;
      seenIdsRef.current.add(item.id);
      setToasts((prev) => [...prev, item].slice(-maxVisible));
    });
  }, [maxVisible]);

  const dismissToast = useCallback((id) => {
    setToasts((prev) => prev.filter((item) => item.id !== id));
  }, []);

  if (toasts.length === 0) {
    return null;
  }

  return (
    <div
      data-testid="toast-stack"
      aria-live="polite"
      className="pointer-events-none fixed top-4 right-4 z-[70] flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2.5"
    >
      {toasts.map((toast) => (
        <SdToastItem
          key={toast.id}
          toast={toast}
          durationMs={durationMs}
          onDismiss={dismissToast}
        />
      ))}
    </div>
  );
}
