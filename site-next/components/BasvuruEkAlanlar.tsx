"use client";

import { useState } from "react";
import type { FormBolum, FormOge } from "@/lib/ilanlar";

const alanSinifi =
  "w-full rounded-ui border-2 border-neutral-200 bg-white px-4 py-3 text-base text-ink outline-none transition focus:border-brand data-[hata=true]:border-red-500 data-[hata=true]:bg-red-50";

function Etiket({ metin, zorunlu }: { metin: string; zorunlu?: boolean }) {
  return (
    <span className="mb-1.5 block text-sm font-semibold text-neutral-600">
      {metin}
      {zorunlu && <b className="ml-1 text-red-600">*</b>}
    </span>
  );
}

function Tablo({ oge }: { oge: FormOge }) {
  const [adet, setAdet] = useState(1);
  const maks = oge.satir ?? 1;
  const kolonlar = oge.kolonlar ?? [];

  return (
    <div>
      <Etiket metin={oge.etiket} zorunlu={oge.zorunlu} />
      <div className="space-y-3">
        {Array.from({ length: adet }, (_, r) => (
          <div key={r} className="grid gap-3 rounded-ui border-2 border-neutral-200 p-3 sm:grid-cols-2">
            {kolonlar.map((kolon, ci) => {
              const ad = `ek[${oge.anahtar}][${r}][${kolon.anahtar}]`;
              return (
                <label key={kolon.anahtar} className="block">
                  <span className="mb-1 block text-xs font-semibold text-neutral-500">{kolon.etiket}</span>
                  {kolon.tip === "secim" ? (
                    <select className={alanSinifi} name={ad} defaultValue="">
                      <option value="">Seçiniz</option>
                      {kolon.secenekler.map((s) => (
                        <option key={s} value={s}>
                          {s}
                        </option>
                      ))}
                    </select>
                  ) : (
                    <input
                      className={alanSinifi}
                      type="text"
                      name={ad}
                      maxLength={kolon.maxlen}
                      required={oge.zorunlu && r === 0 && ci === 0}
                    />
                  )}
                </label>
              );
            })}
          </div>
        ))}
      </div>
      {adet < maks && (
        <button
          type="button"
          onClick={() => setAdet((a) => Math.min(maks, a + 1))}
          className="mt-3 min-h-11 rounded-ui border-2 border-dashed border-neutral-300 px-4 py-2 text-sm font-semibold text-neutral-600 hover:border-brand hover:text-ink"
        >
          + Satır ekle
        </button>
      )}
    </div>
  );
}

function Tekil({ oge }: { oge: FormOge }) {
  return (
    <label className="block">
      <Etiket metin={oge.etiket} zorunlu={oge.zorunlu} />
      {oge.tip === "secim" ? (
        <select className={alanSinifi} name={oge.ad} required={oge.zorunlu} defaultValue="">
          <option value="">Seçiniz</option>
          {oge.secenekler.map((s) => (
            <option key={s} value={s}>
              {s}
            </option>
          ))}
        </select>
      ) : oge.tip === "uzun" ? (
        <textarea className={`${alanSinifi} min-h-24 resize-y`} name={oge.ad} maxLength={oge.maxlen} required={oge.zorunlu} />
      ) : oge.tip === "tarih" ? (
        <input className={alanSinifi} type="date" name={oge.ad} required={oge.zorunlu} />
      ) : (
        <input className={alanSinifi} type="text" name={oge.ad} maxLength={oge.maxlen} required={oge.zorunlu} />
      )}
    </label>
  );
}

export default function BasvuruEkAlanlar({
  bolumler,
  Bolum,
}: {
  bolumler: FormBolum[];
  Bolum: React.ComponentType<{ baslik: string; children: React.ReactNode }>;
}) {
  return (
    <>
      {bolumler.map((bolum) => (
        <Bolum key={bolum.anahtar} baslik={bolum.baslik}>
          {bolum.ogeler.map((oge) => (oge.tip === "tablo" ? <Tablo key={oge.anahtar} oge={oge} /> : <Tekil key={oge.anahtar} oge={oge} />))}
        </Bolum>
      ))}
    </>
  );
}
