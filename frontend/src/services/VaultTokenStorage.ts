import AsyncStorage from '@react-native-async-storage/async-storage';

const VAULT_TOKEN_KEY = '@emberlyn/vault_token';
const VAULT_EXPIRES_KEY = '@emberlyn/vault_token_expires';

/**
 * Stores the short-lived vault unlock token (scope=vault) so the app can
 * present it via X-Vault-Token for locked-item access. Expiry is tracked
 * client-side and the token is dropped once expired.
 */
class VaultTokenStorage {
  async getToken(): Promise<string | null> {
    const [token, expiresRaw] = await Promise.all([
      AsyncStorage.getItem(VAULT_TOKEN_KEY),
      AsyncStorage.getItem(VAULT_EXPIRES_KEY),
    ]);
    if (!token) {
      return null;
    }
    const expires = Number(expiresRaw ?? 0);
    if (expires > 0 && Date.now() >= expires) {
      await this.clear();
      return null;
    }
    return token;
  }

  async setToken(token: string, expiresInSeconds: number): Promise<void> {
    await AsyncStorage.multiSet([
      [VAULT_TOKEN_KEY, token],
      [VAULT_EXPIRES_KEY, String(Date.now() + expiresInSeconds * 1000)],
    ]);
  }

  async isUnlocked(): Promise<boolean> {
    return (await this.getToken()) !== null;
  }

  async clear(): Promise<void> {
    await AsyncStorage.multiRemove([VAULT_TOKEN_KEY, VAULT_EXPIRES_KEY]);
  }
}

export default new VaultTokenStorage();
