/** Contrato del almacenamiento de tokens (sin dependencias nativas). */

export type Tokens = { accessToken: string; refreshToken: string };

export interface TokenStore {
  getAccessToken(): Promise<string | null>;
  getRefreshToken(): Promise<string | null>;
  setTokens(tokens: Tokens): Promise<void>;
  clear(): Promise<void>;
}

/** Store en memoria: solo para tests. */
export function createMemoryTokenStore(initial?: Partial<Tokens>): TokenStore {
  let access = initial?.accessToken ?? null;
  let refresh = initial?.refreshToken ?? null;
  return {
    getAccessToken: async () => access,
    getRefreshToken: async () => refresh,
    setTokens: async (t) => {
      access = t.accessToken;
      refresh = t.refreshToken;
    },
    clear: async () => {
      access = null;
      refresh = null;
    },
  };
}
