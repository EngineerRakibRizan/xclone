import { NextResponse, type NextRequest } from "next/server";
import { SESSION_COOKIE } from "@/lib/config";
import { requestHost, slugFromHost } from "@/lib/host";

const SIGNED_OUT_ONLY = ["/", "/login", "/signup"];

/** Readable by everyone, signed in or not. */
const OPEN_TO_ALL = ["/terms", "/privacy", "/unavailable"];

/**
 * Quick redirects based on the address and on whether a session cookie
 * exists. This is a convenience, not the security check: the API validates
 * the network and the token on every request.
 */
export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;

  // The root domain is the platform's own page; networks live on subdomains.
  if (!slugFromHost(requestHost(request.headers))) {
    return pathname === "/" ? NextResponse.next() : NextResponse.redirect(new URL("/", request.url));
  }

  if (OPEN_TO_ALL.includes(pathname)) {
    return NextResponse.next();
  }

  const signedIn = request.cookies.has(SESSION_COOKIE);

  if (signedIn && SIGNED_OUT_ONLY.includes(pathname)) {
    return NextResponse.redirect(new URL("/home", request.url));
  }

  if (!signedIn && !SIGNED_OUT_ONLY.includes(pathname)) {
    return NextResponse.redirect(new URL("/login", request.url));
  }

  return NextResponse.next();
}

export const config = {
  // Everything except API routes, Next.js internals and static files.
  matcher: ["/((?!api/|_next/|favicon.ico|icon|manifest|.*\\.(?:svg|png|jpg|jpeg|webp|ico|txt|webmanifest)$).*)"],
};
