import { NextResponse, type NextRequest } from "next/server";
import { TOKEN_DESENI } from "@/lib/ilanlar";
import { personelUrl } from "@/lib/personel";
import { siteUrl } from "@/lib/siteurl";

export const runtime = "nodejs";

function hata(durum: number) {
  return new NextResponse(null, { status: durum, headers: { "Cache-Control": "no-store" } });
}

export async function GET(istek: NextRequest) {
  const token = String(istek.nextUrl.searchParams.get("token") ?? "").toLowerCase();
  if (!TOKEN_DESENI.test(token)) return hata(404);

  const taban = personelUrl();
  const anahtar = process.env.PERSONEL_API_KEY ?? "";
  if (!taban || !anahtar) return hata(503);

  const site = siteUrl() ?? istek.nextUrl.origin;
  const hedef = `${site}/kariyer/${token}`;

  try {
    const sonuc = await fetch(
      `${taban}/api/external/kariyer-qr.php?token=${token}&url=${encodeURIComponent(hedef)}`,
      { headers: { "X-Api-Key": anahtar }, next: { revalidate: 3600 }, signal: AbortSignal.timeout(8000) },
    );
    if (!sonuc.ok) return hata(sonuc.status === 404 ? 404 : 502);

    const baslik: Record<string, string> = {
      "Content-Type": "image/png",
      "Cache-Control": "public, max-age=3600",
      "X-Content-Type-Options": "nosniff",
    };
    if (istek.nextUrl.searchParams.get("indir") === "1") {
      baslik["Content-Disposition"] = `attachment; filename="is-ilani-qr-${token.slice(0, 8)}.png"`;
    }
    return new NextResponse(await sonuc.arrayBuffer(), { headers: baslik });
  } catch (e) {
    console.error("kariyer qr: istek başarısız", e);
    return hata(502);
  }
}
