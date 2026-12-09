import React, { useRef, useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { GsapTextWrapper, SdButton } from '@/components/ui/SdComponents';
import { SdToastStack } from '@/components/ui/SdToastStack';
import { useGsapMotion } from '@/hooks/useGsapMotion';

export default function Login() {
  const pageRef = useRef(null);
  const pageProps = usePage()?.props;
  const [showPassword, setShowPassword] = useState(false);
  const { data, setData, post, processing, errors } = useForm({
    login_id: '',
    password: '',
  });

  useGsapMotion(pageRef);

  const handleSubmit = (e) => {
    e.preventDefault();
    post('/login');
  };

  return (
    <>
      <Head title="Sign in" />
      <SdToastStack pageProps={pageProps} />
      <div ref={pageRef} className="grid min-h-screen lg:grid-cols-12">
        {/* Left Saffron Brand Panel */}
        <div className="flex flex-col justify-between bg-[#F9AF17] p-8 sm:p-12 lg:col-span-5">
          <div className="flex items-center gap-3.5">
            <div
              data-gsap="float-logo"
              className="h-12 w-12 shrink-0 overflow-hidden rounded-xl border-2 border-[#111916] bg-white shadow-[0_3px_0_#111916]"
            >
              <img
                src="/Images/Logo.jpeg"
                alt="Lexora Overseas Logo"
                className="h-full w-full object-cover"
              />
            </div>
            <GsapTextWrapper>
              <span className="text-lg font-extrabold tracking-tight text-[#111916]">
                Lexora Overseas
              </span>
            </GsapTextWrapper>
          </div>

          <div className="my-12 space-y-6">
            <GsapTextWrapper className="py-2.5">
              <h1
                data-gsap="float-text"
                className="max-w-sm text-4xl font-extrabold leading-[1.08] tracking-tight text-[#111916] sm:text-5xl"
              >
                Slips, stock and approvals in one place
              </h1>
            </GsapTextWrapper>

            <ul className="space-y-2.5 font-mono text-sm font-medium text-[#111916]">
              {['Check slips', 'Approve stock', 'Trace material'].map((line) => (
                <li key={line}>
                  <GsapTextWrapper>
                    <span className="inline-block">{line}</span>
                  </GsapTextWrapper>
                </li>
              ))}
            </ul>
          </div>

          <GsapTextWrapper float className="py-2">
            <div className="inline-flex flex-wrap items-center gap-2 rounded-full border-2 border-[#111916] bg-[#FFF8E6] px-4 py-1.5 font-mono text-xs font-bold text-[#111916] shadow-[0_3px_0_#111916]">
              <span>Check slips</span>
              <span>·</span>
              <span>Approve stock</span>
              <span>·</span>
              <span>Trace material</span>
            </div>
          </GsapTextWrapper>
        </div>

        {/* Right Alabaster Sign In Form */}
        <div className="flex items-center justify-center bg-[#F7F4EE] p-6 sm:p-12 lg:col-span-7">
          <div data-gsap="card-rise" className="sd-card w-full max-w-md p-7 sm:p-8">
            <h2 className="text-2xl font-extrabold text-[#111916]">Sign in</h2>
            <p className="mt-1.5 font-mono text-xs leading-relaxed text-[#4B5E56]">
              Use the login ID and password your SuperAdmin gave you.
            </p>

            <form onSubmit={handleSubmit} className="mt-6 space-y-4">
              <div>
                <label className="block font-mono text-xs font-bold uppercase tracking-wider text-[#111916]">
                  LOGIN ID *
                </label>
                <input
                  type="text"
                  name="login_id"
                  value={data.login_id}
                  onChange={(e) => setData('login_id', e.target.value)}
                  placeholder="for example neha.joshi"
                  autoComplete="username"
                  className="mt-1.5 w-full rounded-full border-2 border-[#111916] bg-white px-4 py-2.5 font-mono text-sm text-[#111916] focus:outline-none focus:ring-2 focus:ring-[#F9AF17]"
                />
                {errors.login_id && (
                  <p className="mt-1.5 font-mono text-xs font-semibold text-[#D92D4B]">
                    {errors.login_id}
                  </p>
                )}
              </div>

              <div>
                <label className="block font-mono text-xs font-bold uppercase tracking-wider text-[#111916]">
                  PASSWORD *
                </label>
                <div className="mt-1.5 flex items-center gap-2">
                  <input
                    type={showPassword ? 'text' : 'password'}
                    name="password"
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    placeholder="Your password"
                    autoComplete="current-password"
                    className="w-full rounded-full border-2 border-[#111916] bg-white px-4 py-2.5 font-mono text-sm text-[#111916] focus:outline-none focus:ring-2 focus:ring-[#F9AF17]"
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword((prev) => !prev)}
                    className="rounded-full border-2 border-[#111916] bg-white px-4 py-2.5 font-mono text-xs font-bold uppercase text-[#111916] hover:bg-[#FAF7F0]"
                  >
                    {showPassword ? 'HIDE' : 'SHOW'}
                  </button>
                </div>
                {errors.password && (
                  <p className="mt-1.5 font-mono text-xs font-semibold text-[#D92D4B]">
                    {errors.password}
                  </p>
                )}
              </div>

              <div className="pt-2">
                <SdButton
                  type="submit"
                  variant="saffron"
                  size="lg"
                  disabled={processing}
                  className="w-full"
                >
                  {processing ? 'SIGNING IN...' : 'SIGN IN'}
                </SdButton>
              </div>
            </form>

            <div className="mt-5 space-y-2 border-t border-[#111916]/15 pt-4 font-mono text-xs text-[#4B5E56]">
              <p>Forgot your password? Ask your SuperAdmin to reset it.</p>
              <p className="font-semibold text-[#111916]">
                Team Leaders: please use the mobile app.
              </p>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
