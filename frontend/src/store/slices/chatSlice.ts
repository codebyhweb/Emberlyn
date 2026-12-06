import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { chatApi } from '../../api/chat';
import { getErrorMessage } from '../../api/client';
import MessageCache from '../../services/MessageCache';
import type { RootState } from '../index';
import { ChatEvent, ChatMessage, ChatThread, SendMessagePayload } from '../../types/chat';

interface ChatState {
  thread: ChatThread | null;
  messages: ChatMessage[];
  myId: number | null;
  partnerId: number | null;
  hasMore: boolean;
  loading: boolean;
  loadingOlder: boolean;
  sending: boolean;
  sendError: string | null;
  syncError: string | null;
  lastEventId: number;
  partnerTyping: boolean;
  unreadCount: number;
  initialized: boolean;
}

const initialState: ChatState = {
  thread: null,
  messages: [],
  myId: null,
  partnerId: null,
  hasMore: false,
  loading: false,
  loadingOlder: false,
  sending: false,
  sendError: null,
  syncError: null,
  lastEventId: 0,
  partnerTyping: false,
  unreadCount: 0,
  initialized: false,
};

let tempIdCounter = -1;

/**
 * Optimistic message placeholder. Uses a negative id + a client_id so the
 * server response (matched by client_id) cleanly replaces it.
 */
export function buildTempMessage(input: {
  myId: number;
  partnerId: number;
  type: SendMessagePayload['type'];
  content: string;
  client_id: string;
  media_url?: string | null;
  media_meta?: SendMessagePayload['media_meta'];
  local_uri?: string | null;
}): ChatMessage {
  tempIdCounter -= 1;
  return {
    id: tempIdCounter,
    uuid: input.client_id,
    thread_id: 0,
    sender_id: input.myId,
    receiver_id: input.partnerId,
    type: input.type,
    content: input.content,
    media_url: input.media_url ?? null,
    media_meta: input.media_meta ?? null,
    status: 'sent',
    client_id: input.client_id,
    created_at: new Date().toISOString(),
    local_uri: input.local_uri ?? null,
  };
}

/**
 * Insert or replace a message. Replaces by id, or by client_id (which is how
 * an optimistic placeholder gets swapped for the persisted server message).
 */
export function upsertMessage(list: ChatMessage[], incoming: ChatMessage): ChatMessage[] {
  const idx = list.findIndex(
    (m) => m.id === incoming.id || (incoming.client_id != null && m.client_id === incoming.client_id),
  );
  if (idx === -1) {
    return [...list, incoming].sort((a, b) => a.id - b.id);
  }
  const next = [...list];
  next[idx] = { ...next[idx], ...incoming };
  return next.sort((a, b) => a.id - b.id);
}

function applyStatus(
  list: ChatMessage[],
  senderId: number,
  receiverId: number,
  upToId: number,
  status: 'delivered' | 'read',
): ChatMessage[] {
  return list.map((m) =>
    m.sender_id === senderId &&
    m.receiver_id === receiverId &&
    m.id > 0 &&
    m.id <= upToId &&
    m.status !== status
      ? { ...m, status }
      : m,
  );
}

export const initChat = createAsyncThunk(
  'chat/initChat',
  async (partnerId: number, { getState, dispatch }) => {
    const state = getState() as RootState;
    const myId = state.auth.user?.id ?? null;
    dispatch(setIdentity({ myId, partnerId }));

    // Offline-first: show the cached window instantly, then fetch fresh data.
    const cached = await MessageCache.load();
    if (cached && cached.length > 0) {
      dispatch(applyCached(cached));
    }
    dispatch(fetchLatest());
  },
);

export const fetchLatest = createAsyncThunk('chat/fetchLatest', async (_, { rejectWithValue }) => {
  try {
    return await chatApi.messages({ limit: 50 });
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const loadOlder = createAsyncThunk('chat/loadOlder', async (_, { getState, rejectWithValue }) => {
  const state = getState() as RootState;
  const first = state.chat.messages[0];
  try {
    return await chatApi.messages({ before_id: first ? first.id : undefined, limit: 30 });
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const sendMessage = createAsyncThunk(
  'chat/send',
  async (payload: SendMessagePayload, { rejectWithValue }) => {
    try {
      const res = await chatApi.send(payload);
      return res.message;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const syncChat = createAsyncThunk('chat/sync', async (_, { getState, rejectWithValue }) => {
  const state = getState() as RootState;
  try {
    return await chatApi.sync(state.chat.lastEventId);
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const markRead = createAsyncThunk('chat/markRead', async (upToId: number | undefined) => {
  const target = upToId ?? 0;
  try {
    await chatApi.markRead(target);
  } catch {
    // Best effort — the next sync reconciles receipts.
  }
  return target;
});

export const sendTyping = createAsyncThunk('chat/sendTyping', async (isTyping: boolean) => {
  try {
    await chatApi.typing(isTyping);
  } catch {
    // Non-critical.
  }
});

const chatSlice = createSlice({
  name: 'chat',
  initialState,
  reducers: {
    setIdentity(state, action: PayloadAction<{ myId: number | null; partnerId: number | null }>) {
      state.myId = action.payload.myId;
      state.partnerId = action.payload.partnerId;
    },
    applyCached(state, action: PayloadAction<ChatMessage[]>) {
      const known = new Set(state.messages.map((m) => m.client_id ?? String(m.id)));
      const fresh = action.payload.filter((m) => !known.has(m.client_id ?? String(m.id)));
      state.messages = [...state.messages, ...fresh].sort((a, b) => a.id - b.id);
      state.initialized = true;
    },
    addLocalMessage(state, action: PayloadAction<ChatMessage>) {
      state.messages = upsertMessage(state.messages, action.payload);
    },
    removeLocalMessage(state, action: PayloadAction<string>) {
      state.messages = state.messages.filter((m) => m.client_id !== action.payload);
    },
    setPartnerTyping(state, action: PayloadAction<boolean>) {
      state.partnerTyping = action.payload;
    },
    resetChat() {
      return initialState;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(initChat.pending, (state) => {
        state.loading = true;
      })
      .addCase(fetchLatest.pending, (state) => {
        state.loading = true;
        state.syncError = null;
      })
      .addCase(fetchLatest.fulfilled, (state, action) => {
        state.thread = action.payload.thread;
        state.unreadCount = action.payload.unread_count;
        state.hasMore = action.payload.has_more;
        for (const message of action.payload.messages) {
          state.messages = upsertMessage(state.messages, message);
        }
        state.loading = false;
        state.initialized = true;
      })
      .addCase(fetchLatest.rejected, (state, action) => {
        state.loading = false;
        state.syncError =
          typeof action.payload === 'string' ? action.payload : 'Could not load messages.';
      })
      .addCase(loadOlder.pending, (state) => {
        state.loadingOlder = true;
      })
      .addCase(loadOlder.fulfilled, (state, action) => {
        state.hasMore = action.payload.has_more;
        for (const message of action.payload.messages) {
          state.messages = upsertMessage(state.messages, message);
        }
        state.loadingOlder = false;
      })
      .addCase(loadOlder.rejected, (state) => {
        state.loadingOlder = false;
      })
      .addCase(sendMessage.pending, (state) => {
        state.sending = true;
        state.sendError = null;
      })
      .addCase(sendMessage.fulfilled, (state, action) => {
        state.messages = upsertMessage(state.messages, action.payload);
        state.sending = false;
      })
      .addCase(sendMessage.rejected, (state, action) => {
        state.sending = false;
        state.sendError =
          typeof action.payload === 'string' ? action.payload : 'Could not send the message.';
      })
      .addCase(syncChat.fulfilled, (state, action) => {
        state.lastEventId = action.payload.last_event_id;
        state.unreadCount = action.payload.unread_count;
        state.syncError = null;
        for (const event of action.payload.events) {
          applyEvent(state, event);
        }
      })
      .addCase(syncChat.rejected, (state, action) => {
        state.syncError = typeof action.payload === 'string' ? action.payload : 'Sync failed.';
      })
      .addCase(markRead.fulfilled, (state, action) => {
        const upToId = action.payload;
        if (state.partnerId !== null && state.myId !== null) {
          state.messages = applyStatus(state.messages, state.partnerId, state.myId, upToId, 'read');
        }
        state.unreadCount = 0;
      });
  },
});

function applyEvent(state: ChatState, event: ChatEvent): void {
  switch (event.type) {
    case 'message': {
      state.messages = upsertMessage(state.messages, event.payload.message);
      break;
    }
    case 'delivered':
    case 'read': {
      const { user_id, up_to_id } = event.payload;
      if (state.myId !== null) {
        state.messages = applyStatus(state.messages, state.myId, user_id, up_to_id, event.type);
      }
      break;
    }
    case 'typing': {
      if (state.partnerId !== null && event.payload.user_id === state.partnerId) {
        state.partnerTyping = event.payload.is_typing;
      }
      break;
    }
  }
}

export const { setIdentity, applyCached, addLocalMessage, removeLocalMessage, setPartnerTyping, resetChat } =
  chatSlice.actions;
export default chatSlice.reducer;
