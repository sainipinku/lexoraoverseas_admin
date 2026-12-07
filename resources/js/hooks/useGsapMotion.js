import { useEffect } from 'react';
import gsap from 'gsap';

export function useGsapMotion(scopeRef) {
  useEffect(() => {
    const scope = scopeRef?.current;
    if (!scope) return undefined;

    const prefersReduced =
      typeof window !== 'undefined' &&
      typeof window.matchMedia === 'function' &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (prefersReduced) return undefined;

    const ctx = gsap.context(() => {
      const reveals = scope.querySelectorAll('[data-gsap="text-reveal"]');
      if (reveals.length > 0) {
        gsap.from(reveals, {
          y: 26,
          opacity: 0,
          duration: 0.72,
          stagger: 0.1,
          ease: 'power3.out',
          clearProps: 'transform,opacity',
        });
      }

      const cards = scope.querySelectorAll('[data-gsap="card-rise"]');
      if (cards.length > 0) {
        gsap.from(cards, {
          y: 18,
          opacity: 0,
          duration: 0.65,
          stagger: 0.08,
          ease: 'power2.out',
          clearProps: 'transform,opacity',
        });
      }

      const floatingText = scope.querySelectorAll('[data-gsap="float-text"]');
      floatingText.forEach((el, index) => {
        gsap.to(el, {
          y: -6,
          duration: 2.4 + index * 0.25,
          delay: index * 0.18,
          repeat: -1,
          yoyo: true,
          ease: 'sine.inOut',
        });
      });

      const floatingLogo = scope.querySelectorAll('[data-gsap="float-logo"]');
      if (floatingLogo.length > 0) {
        gsap.to(floatingLogo, {
          y: -4,
          rotation: 1.5,
          duration: 2.8,
          repeat: -1,
          yoyo: true,
          ease: 'sine.inOut',
        });
      }
    }, scope);

    return () => ctx.revert();
  }, [scopeRef]);
}
