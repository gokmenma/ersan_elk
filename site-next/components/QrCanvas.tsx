"use client";

import { forwardRef, useEffect, useState } from "react";

type QrNesnesi = {
  addData: (veri: string) => void;
  make: () => void;
  getModuleCount: () => number;
  isDark: (satir: number, sutun: number) => boolean;
};
type QrFabrika = (tip: number, hataSeviyesi: string) => QrNesnesi;

const KUTUPHANE = "https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js";
const BOYUT = 1200;

let yuklenme: Promise<QrFabrika> | null = null;

function kutuphane(): Promise<QrFabrika> {
  const mevcut = (window as unknown as { qrcode?: QrFabrika }).qrcode;
  if (mevcut) return Promise.resolve(mevcut);
  if (!yuklenme) {
    yuklenme = new Promise<QrFabrika>((coz, reddet) => {
      const sc = document.createElement("script");
      sc.src = KUTUPHANE;
      sc.crossOrigin = "anonymous";
      sc.onload = () => {
        const f = (window as unknown as { qrcode?: QrFabrika }).qrcode;
        if (f) coz(f);
        else reddet(new Error("qrcode yüklenemedi"));
      };
      sc.onerror = () => reddet(new Error("qrcode betiği alınamadı"));
      document.head.appendChild(sc);
    }).catch((e) => {
      yuklenme = null;
      throw e;
    });
  }
  return yuklenme;
}

function logoYukle(): Promise<HTMLImageElement | null> {
  return new Promise((coz) => {
    const img = new Image();
    img.onload = () => coz(img);
    img.onerror = () => coz(null);
    img.src = "/images/logo.png";
  });
}

async function ciz(tuval: HTMLCanvasElement, url: string) {
  const fabrika = await kutuphane();
  const qr = fabrika(0, "H");
  qr.addData(url);
  qr.make();

  const n = qr.getModuleCount();
  const sessiz = 3;
  const hucre = BOYUT / (n + sessiz * 2);
  tuval.width = BOYUT;
  tuval.height = BOYUT;
  const c = tuval.getContext("2d");
  if (!c) throw new Error("canvas yok");
  c.fillStyle = "#fff";
  c.fillRect(0, 0, BOYUT, BOYUT);
  c.fillStyle = "#000";
  for (let r = 0; r < n; r++) {
    for (let k = 0; k < n; k++) {
      if (qr.isDark(r, k)) {
        c.fillRect(Math.floor((k + sessiz) * hucre), Math.floor((r + sessiz) * hucre), Math.ceil(hucre), Math.ceil(hucre));
      }
    }
  }

  const logo = await logoYukle();
  if (logo) {
    const pay = Math.round(BOYUT * 0.015);
    let lw = BOYUT * 0.26;
    let lh = (lw * logo.height) / logo.width;
    if (lh > BOYUT * 0.22) {
      lw = (lw * BOYUT * 0.22) / lh;
      lh = BOYUT * 0.22;
    }
    c.fillStyle = "#fff";
    c.fillRect((BOYUT - lw) / 2 - pay, (BOYUT - lh) / 2 - pay, lw + 2 * pay, lh + 2 * pay);
    c.drawImage(logo, (BOYUT - lw) / 2, (BOYUT - lh) / 2, lw, lh);
  }
}

export function qrIndir(tuval: HTMLCanvasElement | null, dosyaAdi: string) {
  if (!tuval) return;
  const a = document.createElement("a");
  a.href = tuval.toDataURL("image/png");
  a.download = dosyaAdi;
  document.body.appendChild(a);
  a.click();
  a.remove();
}

const QrCanvas = forwardRef<HTMLCanvasElement, { url: string; className?: string; etiket: string }>(function QrCanvas(
  { url, className, etiket },
  ref,
) {
  const [durum, setDurum] = useState<"yukleniyor" | "hazir" | "hata">("yukleniyor");
  const [tuval, setTuval] = useState<HTMLCanvasElement | null>(null);

  useEffect(() => {
    if (!tuval) return;
    let iptal = false;
    ciz(tuval, url).then(
      () => {
        if (!iptal) setDurum("hazir");
      },
      (e) => {
        console.error("qr çizilemedi", e);
        if (!iptal) setDurum("hata");
      },
    );
    return () => {
      iptal = true;
    };
  }, [tuval, url]);

  return (
    <div className="relative flex h-full w-full items-center justify-center">
      <canvas
        ref={(el) => {
          setTuval(el);
          if (typeof ref === "function") ref(el);
          else if (ref) ref.current = el;
        }}
        role="img"
        aria-label={etiket}
        className={`${className ?? ""} ${durum === "hazir" ? "" : "invisible"}`}
      />
      {durum !== "hazir" && (
        <span className="absolute text-sm text-neutral-500">{durum === "hata" ? "QR oluşturulamadı." : "QR yükleniyor..."}</span>
      )}
    </div>
  );
});

export default QrCanvas;
