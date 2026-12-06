import AsyncStorage from '@react-native-async-storage/async-storage';
import { ChatMessage } from '../types/chat';

const KEY = '@emberlyn/chat/messages';
const MAX_CACHED = 200;

/**
 * Local cache of the most recent messages, enabling offline viewing
 * and instant screen restore. Newer data is merged in from the server
 * on the next sync.
 */
class MessageCache {
  async load(): Promise<ChatMessage[] | null> {
    const raw = await AsyncStorage.getItem(KEY);
    if (!raw) {
      return null;
    }
    try {
      const parsed = JSON.parse(raw);
      return Array.isArray(parsed) ? (parsed as ChatMessage[]) : null;
    } catch {
      return null;
    }
  }

  async save(messages: ChatMessage[]): Promise<void> {
    const slice = messages.slice(-MAX_CACHED);
    await AsyncStorage.setItem(KEY, JSON.stringify(slice));
  }

  async clear(): Promise<void> {
    await AsyncStorage.removeItem(KEY);
  }
}

export default new MessageCache();
