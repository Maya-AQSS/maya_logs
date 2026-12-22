import { useEffect, useState } from 'react';

/** Segundos desde un instante, al compás del reloj mientras `active`: entre dos respuestas, las barras avanzan. */
export function useSecondsSince(timestamp: number, active: boolean): number {
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    if (!active) return;
    const timer = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(timer);
  }, [active]);

  return active && timestamp > 0 ? Math.max(0, Math.round((now - timestamp) / 1000)) : 0;
}
