import { hardNavigate } from "./browser";

/**
 * Browser-side API helper. Requests go to this app's own /api/x/* route, which
 * attaches the session token server-side and forwards to the Laravel API.
 */
export class RequestError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors: Record<string, string[]> = {},
  ) {
    super(message);
  }

  /** First validation message for a field, if any. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

type Options = {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  body?: unknown;
  signal?: AbortSignal;
};

export async function request<T>(path: string, { method = "GET", body, signal }: Options = {}): Promise<T> {
  const isForm = body instanceof FormData;

  let response: Response;
  try {
    response = await fetch(path, {
      method,
      signal,
      headers: {
        Accept: "application/json",
        ...(body !== undefined && !isForm ? { "Content-Type": "application/json" } : {}),
      },
      body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    });
  } catch (error) {
    if (error instanceof DOMException && error.name === "AbortError") {
      throw error;
    }
    throw new RequestError(0, "Can't reach the server. Check your connection and try again.");
  }

  if (response.status === 401 && path.startsWith("/api/x/")) {
    hardNavigate("/login");
  }

  const payload = await response.json().catch(() => null);

  if (!response.ok) {
    throw new RequestError(
      response.status,
      payload?.message ?? (response.status === 429 ? "Too many requests. Wait a moment and try again." : "Something went wrong. Try again."),
      payload?.errors ?? {},
    );
  }

  return payload as T;
}

/** Shorthand for calls that go through to the Laravel API. */
export const x = <T,>(path: string, options?: Options) => request<T>(`/api/x${path}`, options);
