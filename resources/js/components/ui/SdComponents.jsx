import React, { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { cn, sanitizePhoneInput } from '@/lib/utils';

export function SdCard({ className, lift = false, children, ...props }) {
  return (
    <div
      className={cn('sd-card p-5', lift && 'sd-card-lift', className)}
      {...props}
    >
      {children}
    </div>
  );
}

export function SdButton({
  variant = 'white',
  size = 'md',
  className,
  children,
  ...props
}) {
  const variants = {
    saffron: 'bg-[#F9AF17] text-[#111916] hover:bg-[#f2a60d]',
    emerald: 'bg-[#4FD18B] text-[#111916] hover:bg-[#3dc67e]',
    crimson: 'bg-[#E12D4B] text-white hover:bg-[#cc213d]',
    forest: 'bg-[#111916] text-white hover:bg-[#1e2c27]',
    white: 'bg-white text-[#111916] hover:bg-[#FAF7F0]',
  };

  const sizes = {
    sm: 'px-3.5 py-1.5 text-xs',
    md: 'px-5 py-2.5 text-xs',
    lg: 'px-6 py-3 text-sm',
  };

  return (
    <button
      className={cn('sd-btn inline-flex items-center justify-center gap-2 uppercase', variants[variant], sizes[size], className)}
      {...props}
    >
      {children}
    </button>
  );
}

export function SdBadge({ tone = 'neutral', className, children }) {
  const tones = {
    saffron: 'bg-[#F9AF17] text-[#111916]',
    mint: 'bg-[#DCF8E9] text-[#145335]',
    ice: 'bg-[#E7EEFB] text-[#1F3F7A]',
    blush: 'bg-[#FDE4E8] text-[#8F1D33]',
    amber: 'bg-[#FEF3C7] text-[#78350F]',
    purple: 'bg-[#E9D8FD] text-[#44337A]',
    dark: 'bg-[#111916] text-white',
    neutral: 'bg-white text-[#111916]',
  };

  return (
    <span
      className={cn(
        'inline-flex items-center rounded-full border-[1.5px] border-[#111916] px-2.5 py-0.5 text-xs font-semibold',
        tones[tone] || tones.neutral,
        className
      )}
    >
      {children}
    </span>
  );
}

export function SdPageHeader({ title, tag, subtitle, actions }) {
  return (
    <div className="mb-5 flex flex-wrap items-start justify-between gap-4 sd-title-rise">
      <div>
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-3xl font-extrabold tracking-tight text-[#111916]">{title}</h1>
          {tag && <SdBadge tone="saffron">{tag}</SdBadge>}
        </div>
        {subtitle && (
          <p className="mt-1 font-mono text-sm text-[#4B5E56]">{subtitle}</p>
        )}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2.5">{actions}</div>}
    </div>
  );
}

export function GsapTextWrapper({
  as: Component = 'div',
  float = false,
  className,
  innerClassName,
  children,
}) {
  const isInline = Component === 'span';
  const InnerTag = isInline ? 'span' : 'div';

  return (
    <Component
      data-gsap="text-wrapper"
      className={cn(isInline ? 'inline-block overflow-hidden align-bottom' : 'overflow-hidden', className)}
    >
      <InnerTag
        data-gsap={float ? 'float-text' : 'text-reveal'}
        className={cn(isInline ? 'inline-block will-change-transform' : 'will-change-transform', innerClassName)}
      >
        {children}
      </InnerTag>
    </Component>
  );
}

export function SdStatCard({ label, value, subtext, valueColor = 'text-[#111916]', active = false, onClick }) {
  const Comp = onClick ? 'button' : 'div';
  return (
    <Comp
      type={onClick ? 'button' : undefined}
      onClick={onClick}
      className={cn(
        'sd-card-sm sd-card-lift p-4 text-left w-full',
        active && 'ring-2 ring-[#F9AF17] bg-[#FFFDF7]'
      )}
    >
      <div className="font-mono text-xs font-bold uppercase tracking-wider text-[#4B5E56]">
        {label}
      </div>
      <div className={cn('mt-1.5 font-mono text-3xl font-extrabold tracking-tight', valueColor)}>
        {value}
      </div>
      {subtext && (
        <div className="mt-1 font-mono text-xs text-[#4B5E56]">{subtext}</div>
      )}
    </Comp>
  );
}

export function SdInput({ className, ...props }) {
  return (
    <input
      className={cn(
        'w-full rounded-xl border-2 border-[#111916] bg-white px-3.5 py-2 text-sm font-medium text-[#111916] placeholder:text-[#6C7B74] focus:outline-none focus:ring-2 focus:ring-[#F9AF17]',
        className
      )}
      {...props}
    />
  );
}

export function SdPhoneInput({ value = '', onChangeValue, placeholder = '10-digit mobile number', ...props }) {
  return (
    <SdInput
      type="tel"
      inputMode="numeric"
      maxLength={10}
      pattern="[0-9]{1,10}"
      placeholder={placeholder}
      value={value}
      onChange={(e) => onChangeValue?.(sanitizePhoneInput(e.target.value))}
      {...props}
    />
  );
}

export function SdSearchInput({ type = 'text', className, ...props }) {
  return (
    <input
      type={type}
      className={cn(
        'h-10 w-full rounded-full border-[1.75px] border-[#111916] bg-white px-4 font-mono text-xs text-[#111916] placeholder:text-[#6C7B74] focus:outline-none focus:ring-2 focus:ring-[#F9AF17]',
        className
      )}
      {...props}
    />
  );
}

export function SdSelect({ className, wrapperClassName, children, ...props }) {
  return (
    <div className={cn('relative inline-flex items-center', wrapperClassName)}>
      <select
        className={cn(
          'h-10 w-full cursor-pointer appearance-none rounded-full border-[1.75px] border-[#111916] bg-white pl-4 pr-10 text-xs font-semibold text-[#111916] focus:outline-none focus:ring-2 focus:ring-[#F9AF17]',
          className
        )}
        {...props}
      >
        {children}
      </select>
      <ChevronDown
        aria-hidden="true"
        className="pointer-events-none absolute right-3.5 h-4 w-4 shrink-0 text-[#111916]"
      />
    </div>
  );
}

export function SdAlert({
  tone = 'error',
  message,
  resetKey = null,
  durationMs = 6000,
  className,
}) {
  const [phase, setPhase] = useState(message ? 'visible' : 'closed');

  useEffect(() => {
    if (!message) {
      setPhase('closed');
      return undefined;
    }

    setPhase('visible');

    if (!durationMs || durationMs <= 0) {
      return undefined;
    }

    const closeTimer = setTimeout(() => {
      setPhase('closing');
    }, durationMs);

    const removeTimer = setTimeout(() => {
      setPhase('closed');
    }, durationMs + 320);

    return () => {
      clearTimeout(closeTimer);
      clearTimeout(removeTimer);
    };
  }, [message, resetKey, durationMs]);

  if (!message || phase === 'closed') {
    return null;
  }

  const tones = {
    success: 'bg-[#DCF8E9] text-[#145335]',
    error: 'bg-[#FDE4E8] text-[#8F1D33]',
  };

  return (
    <div
      role="alert"
      data-alert-phase={phase}
      className={cn(
        'mb-4 flex items-center justify-between gap-3 rounded-xl border-2 border-[#111916] px-4 py-2.5 text-sm font-semibold transition-all duration-300 ease-out',
        tones[tone] || tones.error,
        phase === 'closing' ? 'pointer-events-none -translate-y-1.5 opacity-0' : 'translate-y-0 opacity-100',
        className
      )}
    >
      <span>{message}</span>
      <button
        type="button"
        aria-label="Close notice"
        onClick={() => setPhase('closed')}
        className="shrink-0 rounded-full border border-[#111916]/30 bg-white/70 px-2.5 py-0.5 font-mono text-[10px] font-bold uppercase text-[#111916] hover:bg-white"
      >
        CLOSE
      </button>
    </div>
  );
}

export function SdToggle({
  checked = false,
  onChange,
  onLabel = 'Active',
  offLabel = 'Inactive',
  disabled = false,
  className,
  ...props
}) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={Boolean(checked)}
      disabled={disabled}
      onClick={() => onChange?.(!checked)}
      className={cn(
        'inline-flex h-[40px] items-center gap-3 rounded-xl border-2 border-[#111916] bg-white px-3.5 text-sm font-medium text-[#111916] transition-colors focus:outline-none focus:ring-2 focus:ring-[#F9AF17] disabled:opacity-50',
        className
      )}
      {...props}
    >
      <span
        aria-hidden="true"
        className={cn(
          'relative inline-flex h-5 w-10 shrink-0 items-center rounded-full border-2 border-[#111916] transition-colors',
          checked ? 'bg-[#4FD18B]' : 'bg-[#E5E0D5]'
        )}
      >
        <span
          className={cn(
            'inline-block h-3.5 w-3.5 transform rounded-full border-[1.5px] border-[#111916] bg-white transition-transform',
            checked ? 'translate-x-5' : 'translate-x-0.5'
          )}
        />
      </span>
      <span className="font-mono text-xs font-bold">{checked ? onLabel : offLabel}</span>
    </button>
  );
}

export function SdModal({ open, title, onClose, children, maxWidth = 'max-w-lg' }) {
  if (!open) return null;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-[#111916]/50 p-4 backdrop-blur-[1px]">
      <div className={cn('sd-card w-full bg-[#F7F4EE] p-6', maxWidth)}>
        <div className="mb-4 flex items-center justify-between border-b-2 border-[#111916]/15 pb-3">
          <h3 className="text-lg font-extrabold text-[#111916]">{title}</h3>
          <button
            type="button"
            onClick={onClose}
            className="rounded-full border-[1.5px] border-[#111916] bg-white px-3 py-1 text-xs font-bold hover:bg-[#FAF7F0]"
          >
            CLOSE
          </button>
        </div>
        {children}
      </div>
    </div>
  );
}

export function SdPagination({ paginator }) {
  if (!paginator || !paginator.links || paginator.last_page <= 1) {
    return paginator?.total > 0 ? (
      <p className="mt-4 font-mono text-xs text-[#4B5E56]">
        Showing {paginator.from} to {paginator.to} of {paginator.total}.
      </p>
    ) : null;
  }

  return (
    <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
      <p className="font-mono text-xs text-[#4B5E56]">
        Showing {paginator.from || 0} to {paginator.to || 0} of {paginator.total || 0}.
      </p>
      <div className="flex flex-wrap items-center gap-1.5">
        {paginator.links.map((link, idx) => (
          link.url ? (
            <Link
              key={idx}
              href={link.url}
              className={cn(
                'rounded-full border-[1.5px] border-[#111916] px-3 py-1 text-xs font-bold',
                link.active ? 'bg-[#111916] text-white' : 'bg-white text-[#111916] hover:bg-[#FAF7F0]'
              )}
              dangerouslySetInnerHTML={{ __html: link.label }}
            />
          ) : (
            <span
              key={idx}
              className="rounded-full border-[1.5px] border-[#111916]/30 px-3 py-1 text-xs text-[#6C7B74]"
              dangerouslySetInnerHTML={{ __html: link.label }}
            />
          )
        ))}
      </div>
    </div>
  );
}

export { SdToastStack } from '@/components/ui/SdToastStack';
