export type MessageType = 'text' | 'image' | 'video' | 'voice' | 'file';
export type MessageStatus = 'sent' | 'delivered' | 'read';

export interface MediaMeta {
  size: number;
  mime: string;
  width?: number;
  height?: number;
  duration?: number;
}

export interface ChatMessage {
  id: number;
  uuid: string;
  thread_id: number;
  sender_id: number;
  receiver_id: number;
  type: MessageType;
  content: string;
  media_url: string | null;
  media_meta: MediaMeta | null;
  status: MessageStatus;
  client_id: string | null;
  created_at: string;
  /**
   * Client-only: the local file uri while a message is still uploading/optimistic.
   * Never sent to the server.
   */
  local_uri?: string | null;
}

export interface ChatThread {
  id: number;
  uuid: string;
  pair_id: number;
  last_message_id: number | null;
  last_message_at: string | null;
  created_at: string;
}

export interface MessagesResponse {
  thread: ChatThread | null;
  messages: ChatMessage[];
  unread_count: number;
  has_more: boolean;
}

export interface SendMessagePayload {
  receiver_id: number;
  type: MessageType;
  content: string;
  client_id?: string;
  media_url?: string | null;
  media_meta?: MediaMeta | null;
}

export type ChatEvent =
  | { id: number; type: 'message'; payload: { message: ChatMessage } }
  | { id: number; type: 'delivered' | 'read'; payload: { user_id: number; up_to_id: number } }
  | { id: number; type: 'typing'; payload: { user_id: number; is_typing: boolean } };

export interface ChatSyncResponse {
  last_event_id: number;
  events: ChatEvent[];
  unread_count: number;
}
