"use client";

import { useRef, useState } from "react";
import QrCanvas, { qrIndir } from "@/components/QrCanvas";

export default function QrButonu({ token, baslik }: { token: string; baslik: string }) {
  const kutu = useRef<HTMLDialogElement>(null);
  const tuval = useRef<HTMLCanvasElement>(null);
  const [acildi, setAcildi] = useState(false);

  function ac() {
    setAcildi(true);
    kutu.current?.showModal();
  }

  return (
    <>
      <button
        type="button"
        onClick={ac}
        aria-label={`${baslik} ilanı için QR kodu göster`}
        className="inline-flex items-center justify-center gap-2 rounded-ui border-2 border-ink px-5 py-3.5 font-display text-lg font-bold uppercase tracking-wide text-ink transition hover:bg-ink hover:text-white"
      >
        <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
          <path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM20 14v3M14 20h3M20 20v1" />
        </svg>
        QR
      </button>

      <dialog
        ref={kutu}
        onClick={(e) => {
          if (e.target === kutu.current) kutu.current?.close();
        }}
        className="m-auto w-[min(92vw,380px)] rounded-ui p-0 backdrop:bg-black/50"
      >
        <div className="p-6 text-center">
          <h3 className="font-display text-xl font-extrabold uppercase text-ink">{baslik}</h3>
          <p className="mt-1 text-sm text-neutral-500">Telefonunuzla okutarak ilana ulaşın.</p>
          <div className="relative mx-auto mt-4 flex min-h-64 w-64 items-center justify-center rounded-ui border border-neutral-200 bg-white p-1">
            {acildi && (
              <QrCanvas
                ref={tuval}
                url={`${window.location.origin}/kariyer/${token}`}
                etiket={`${baslik} ilanı QR kodu`}
                baslik={baslik}
                className="h-auto w-full"
              />
            )}
          </div>
          <div className="mt-5 flex justify-center gap-3">
            <button
              type="button"
              onClick={() => qrIndir(tuval.current, `is-ilani-qr-${token.slice(0, 8)}.png`)}
              className="rounded-ui border-2 border-ink px-4 py-2 text-sm font-semibold uppercase tracking-wide text-ink hover:bg-ink hover:text-white"
            >
              QR&apos;ı İndir
            </button>
            <button
              type="button"
              onClick={() => kutu.current?.close()}
              className="rounded-ui bg-ink px-4 py-2 text-sm font-semibold uppercase tracking-wide text-white hover:bg-brand hover:text-ink"
            >
              Kapat
            </button>
          </div>
        </div>
      </dialog>
    </>
  );
}
