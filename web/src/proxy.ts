import { NextResponse, type NextRequest } from "next/server";
import { SESSION_COOKIE } from "@/lib/config";

const SIGNED_OUT_ONLY = ["/", "/login", "/signup"];

/**
 * Quick redirects based on whether a session cookie exists. This is a
 * convenience, not the security check: the API validates the token on
 * every request.
 */
export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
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
