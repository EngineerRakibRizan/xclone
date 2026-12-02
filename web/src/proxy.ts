import { NextResponse, type NextRequest } from "next/server";
import { ADMIN_COOKIE, SESSION_COOKIE } from "@/lib/config";
import { isAdminHost, publicUrl, requestHost, slugFromHost } from "@/lib/host";

const SIGNED_OUT_ONLY = ["/", "/login", "/signup", "/forgot-password"];

/** Readable by everyone, signed in or not. */
const OPEN_TO_ALL = ["/terms", "/privacy", "/unavailable", "/reset-password", "/verify-email"];

/**
 * Quick routing based on the address and on whether a session cookie
 * exists. This is a convenience, not the security check: the API validates
 * the network and the token on every request.
 */
export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  const host = requestHost(request.headers);

  // The platform owner's dashboard lives on its own address. Its pages are
  // kept under /platform and are not reachable from any other address.
  if (isAdminHost(host)) {
    const signedIn = request.cookies.has(ADMIN_COOKIE);

    if (!signedIn && pathname !== "/login") {
      return NextResponse.redirect(publicUrl("/login", request.headers, request.url));
    }
    if (signedIn && pathname === "/login") {
      return NextResponse.redirect(publicUrl("/", request.headers, request.url));
    }

    const url = request.nextUrl.clone();
    url.pathname = `/platform${pathname === "/" ? "" : pathname}`;
    return NextResponse.rewrite(url);
  }

  if (pathname === "/platform" || pathname.startsWith("/platform/")) {
    return NextResponse.redirect(publicUrl("/", request.headers, request.url));
  }

  // The root domain is the platform's own page; networks live on subdomains.
  if (!slugFromHost(host)) {
    return pathname === "/" ? NextResponse.next() : NextResponse.redirect(publicUrl("/", request.headers, request.url));
  }

  if (OPEN_TO_ALL.includes(pathname)) {
    return NextResponse.next();
  }

  const signedIn = request.cookies.has(SESSION_COOKIE);

  // An administrator looking at their own landing page.
  if (signedIn && pathname === "/" && request.nextUrl.searchParams.has("preview")) {
    return NextResponse.next();
  }

  if (signedIn && SIGNED_OUT_ONLY.includes(pathname)) {
    return NextResponse.redirect(publicUrl("/home", request.headers, request.url));
  }

  if (!signedIn && !SIGNED_OUT_ONLY.includes(pathname)) {
    return NextResponse.redirect(publicUrl("/login", request.headers, request.url));
  }

  return NextResponse.next();
}

export const config = {
  // Everything except API routes, Next.js internals and static files.
  matcher: ["/((?!api/|_next/|favicon.ico|icon|manifest|.*\\.(?:svg|png|jpg|jpeg|webp|ico|txt|webmanifest)$).*)"],
};
