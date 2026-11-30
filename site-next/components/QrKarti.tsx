"use client";

import { useRef, useState } from "react";
import QrCanvas, { qrIndir } from "@/components/QrCanvas";

export default function QrKarti({ token, baslik }: { token: string; baslik: string }) {
  const tuval = useRef<HTMLCanvasElement>(null);
  const [url] = useState(() => (typeof window === "undefined" ? "" : `${window.location.origin}/kariyer/${token}`));

  return (
    <div className="mt-6 border-t border-neutral-200 pt-5 text-center">
      <h3 className="font-display text-lg font-bold uppercase text-ink">QR ile Paylaş</h3>
      <div className="mx-auto mt-3 h-48 w-48 rounded-ui border border-neutral-200 bg-white p-1">
        {url && <QrCanvas ref={tuval} url={url} etiket={`${baslik} ilanı QR kodu`} className="h-full w-full" />}
      </div>
      <button
        type="button"
        onClick={() => qrIndir(tuval.current, `is-ilani-qr-${token.slice(0, 8)}.png`)}
        className="mt-3 inline-block rounded-ui border border-neutral-300 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-ink hover:bg-ink/5"
      >
        QR&apos;ı İndir
      </button>
    </div>
  );
}
