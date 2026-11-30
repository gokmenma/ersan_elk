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

async function ciz(tuval: HTMLCanvasElement, url: string, baslik?: string) {
  const fabrika = await kutuphane();
  const qr = fabrika(0, "H");
  qr.addData(url);
  qr.make();

  const n = qr.getModuleCount();
  const sessiz = 3;
  const hucre = BOYUT / (n + sessiz * 2);
  const altAlan = baslik ? Math.round(BOYUT * 0.2) : 0;
  tuval.width = BOYUT;
  tuval.height = BOYUT + altAlan;
  const c = tuval.getContext("2d");
  if (!c) throw new Error("canvas yok");
  c.fillStyle = "#fff";
  c.fillRect(0, 0, BOYUT, BOYUT + altAlan);
  c.fillStyle = "#000";
  for (let r = 0; r < n; r++) {
    for (let k = 0; k < n; k++) {
      if (qr.isDark(r, k)) {
        c.fillRect(Math.floor((k + sessiz) * hucre), Math.floor((r + sessiz) * hucre), Math.ceil(hucre), Math.ceil(hucre));
      }
    }
  }

  const logo = await logoYukle();
  if (baslik) {
    try {
      await document.fonts.load(`700 60px ${getComputedStyle(document.body).fontFamily}`);
    } catch {}
    baslikCiz(c, baslik, altAlan);
  }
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

function baslikCiz(c: CanvasRenderingContext2D, baslik: string, altAlan: number) {
  const aile = getComputedStyle(document.body).fontFamily || "Arial, sans-serif";
  const metin = baslik.toLocaleUpperCase("tr-TR");
  let boy = Math.round(BOYUT * 0.06);
  const sar = () => {
    c.font = `700 ${boy}px ${aile}`;
    const cikti: string[] = [];
    let satir = "";
    for (const kelime of metin.split(/\s+/).filter(Boolean)) {
      const t = satir ? `${satir} ${kelime}` : kelime;
      if (c.measureText(t).width <= BOYUT * 0.9 || !satir) satir = t;
      else {
        cikti.push(satir);
        satir = kelime;
      }
    }
    if (satir) cikti.push(satir);
    return cikti;
  };
  let satirlar = sar();
  while ((satirlar.length > 2 || satirlar.some((s) => c.measureText(s).width > BOYUT * 0.92)) && boy > BOYUT * 0.034) {
    boy -= 2;
    satirlar = sar();
  }
  satirlar = satirlar.slice(0, 2);
  c.fillStyle = "#111";
  c.textAlign = "center";
  c.textBaseline = "middle";
  const yuk = boy * 1.2;
  const ilkY = BOYUT + altAlan / 2 - ((satirlar.length - 1) * yuk) / 2;
  satirlar.forEach((s, i) => c.fillText(s, BOYUT / 2, ilkY + i * yuk));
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

const QrCanvas = forwardRef<HTMLCanvasElement, { url: string; className?: string; etiket: string; baslik?: string }>(function QrCanvas(
  { url, className, etiket, baslik },
  ref,
) {
  const [durum, setDurum] = useState<"yukleniyor" | "hazir" | "hata">("yukleniyor");
  const [tuval, setTuval] = useState<HTMLCanvasElement | null>(null);

  useEffect(() => {
    if (!tuval) return;
    let iptal = false;
    ciz(tuval, url, baslik).then(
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
  }, [tuval, url, baslik]);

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
