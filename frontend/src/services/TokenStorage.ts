import AsyncStorage from '@react-native-async-storage/async-storage';
import { MeResponse } from '../types';

const ACCESS_TOKEN_KEY = '@emberlyn/access_token';
const SESSION_KEY = '@emberlyn/session';

/**
 * Persists the JWT (and a cached session snapshot) in AsyncStorage so
 * sessions survive app restarts and restore instantly, even offline.
 */
class TokenStorage {
  async getAccessToken(): Promise<string | null> {
    return AsyncStorage.getItem(ACCESS_TOKEN_KEY);
  }

  async setAccessToken(token: string): Promise<void> {
    await AsyncStorage.setItem(ACCESS_TOKEN_KEY, token);
  }

  async getSession(): Promise<MeResponse | null> {
    const raw = await AsyncStorage.getItem(SESSION_KEY);
    if (!raw) {
      return null;
    }
    try {
      return JSON.parse(raw) as MeResponse;
    } catch {
      return null;
    }
  }

  async setSession(session: MeResponse): Promise<void> {
    await AsyncStorage.setItem(SESSION_KEY, JSON.stringify(session));
  }

  async clear(): Promise<void> {
    await AsyncStorage.multiRemove([ACCESS_TOKEN_KEY, SESSION_KEY]);
  }
}

export default new TokenStorage();
