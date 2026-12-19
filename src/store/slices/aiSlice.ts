import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { aiAnalyticsApi, aiChatApi, aiInsightsApi, aiMemoryApi } from '../../api/ai';
import { getErrorMessage } from '../../api/client';
import {
  AIAnalytics,
  AIConversation,
  AIInsight,
  AIMemory,
  AIMessage,
  AIRecommendation,
  AIRouting,
  AIUsageSummary,
} from '../../types/ai';

interface AIState {
  conversations: AIConversation[];
  messagesByConversation: Record<number, AIMessage[]>;
  memories: AIMemory[];
  insights: AIInsight[];
  recommendations: AIRecommendation[];
  analytics: AIAnalytics | null;
  usage: AIUsageSummary | null;
  routing: AIRouting | null;
  sending: boolean;
  loading: boolean;
  error: string | null;
}

const initialState: AIState = {
  conversations: [],
  messagesByConversation: {},
  memories: [],
  insights: [],
  recommendations: [],
  analytics: null,
  usage: null,
  routing: null,
  sending: false,
  loading: false,
  error: null,
};

export const fetchAIAnalytics = createAsyncThunk('ai/analytics', async (_, { rejectWithValue }) => {
  try {
    return await aiAnalyticsApi.analytics();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchConversations = createAsyncThunk('ai/conversations', async (_, { rejectWithValue }) => {
  try {
    const res = await aiChatApi.conversations();
    return res.conversations;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchConversation = createAsyncThunk(
  'ai/conversation',
  async (id: number, { rejectWithValue }) => {
    try {
      return await aiChatApi.conversation(id);
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const deleteConversation = createAsyncThunk('ai/deleteConversation', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await aiChatApi.remove(id);
    dispatch(removeConversation(id));
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const sendMessage = createAsyncThunk(
  'ai/send',
  async (
    payload: { message: string; assistant?: string; conversation_id?: number },
    { dispatch, rejectWithValue },
  ) => {
    try {
      const res = await aiChatApi.send(payload);
      const userMessage: AIMessage = {
        id: -Date.now(),
        uuid: '',
        conversation_id: res.conversation_id,
        role: 'user',
        content: payload.message,
        token_count: 0,
        model_used: null,
        latency_ms: null,
        created_at: new Date().toISOString(),
      };
      const replyMessage: AIMessage = {
        id: -Date.now() - 1,
        uuid: '',
        conversation_id: res.conversation_id,
        role: 'assistant',
        content: res.reply,
        token_count: 0,
        model_used: res.model_used,
        latency_ms: null,
        created_at: new Date().toISOString(),
      };
      dispatch(appendMessages({ conversationId: res.conversation_id, messages: [userMessage, replyMessage] }));
      dispatch(upsertConversation(res.conversation));
      return res;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchMemories = createAsyncThunk(
  'ai/memories',
  async (params: { type?: string; q?: string } = {}, { rejectWithValue }) => {
    try {
      const res = await aiMemoryApi.list(params);
      return res.memories;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const saveMemory = createAsyncThunk(
  'ai/saveMemory',
  async (payload: { memory_type: string; content: string }, { dispatch, rejectWithValue }) => {
    try {
      const res = await aiMemoryApi.save(payload);
      dispatch(addMemory(res.memory));
      return res.memory;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const deleteMemory = createAsyncThunk('ai/deleteMemory', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await aiMemoryApi.remove(id);
    dispatch(removeMemory(id));
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchInsights = createAsyncThunk('ai/insights', async (type = 'all', { rejectWithValue }) => {
  try {
    const res = await aiInsightsApi.list({ type });
    return res.insights;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchRecommendations = createAsyncThunk('ai/recommendations', async (_, { rejectWithValue }) => {
  try {
    const res = await aiInsightsApi.recommendations();
    return res.recommendations;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const refreshInsights = createAsyncThunk('ai/refreshInsights', async (_, { dispatch, rejectWithValue }) => {
  try {
    const res = await aiInsightsApi.refresh();
    dispatch(setInsights(res.insights));
    return res.insights;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchUsage = createAsyncThunk('ai/usage', async (_, { rejectWithValue }) => {
  try {
    return await aiAnalyticsApi.usage();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

const aiSlice = createSlice({
  name: 'ai',
  initialState,
  reducers: {
    setConversations(state, action: PayloadAction<AIConversation[]>) {
      state.conversations = action.payload;
    },
    upsertConversation(state, action: PayloadAction<AIConversation>) {
      const incoming = action.payload;
      const idx = state.conversations.findIndex((c) => c.id === incoming.id);
      if (idx >= 0) {
        state.conversations[idx] = incoming;
      } else {
        state.conversations = [incoming, ...state.conversations];
      }
    },
    removeConversation(state, action: PayloadAction<number>) {
      state.conversations = state.conversations.filter((c) => c.id !== action.payload);
      delete state.messagesByConversation[action.payload];
    },
    setMessages(state, action: PayloadAction<{ conversationId: number; messages: AIMessage[] }>) {
      state.messagesByConversation[action.payload.conversationId] = action.payload.messages;
    },
    appendMessages(state, action: PayloadAction<{ conversationId: number; messages: AIMessage[] }>) {
      const { conversationId, messages } = action.payload;
      const existing = state.messagesByConversation[conversationId] ?? [];
      state.messagesByConversation[conversationId] = [...existing, ...messages];
    },
    setMemories(state, action: PayloadAction<AIMemory[]>) {
      state.memories = action.payload;
    },
    addMemory(state, action: PayloadAction<AIMemory>) {
      state.memories = [action.payload, ...state.memories.filter((m) => m.id !== action.payload.id)];
    },
    removeMemory(state, action: PayloadAction<number>) {
      state.memories = state.memories.filter((m) => m.id !== action.payload);
    },
    setInsights(state, action: PayloadAction<AIInsight[]>) {
      state.insights = action.payload;
    },
    setRecommendations(state, action: PayloadAction<AIRecommendation[]>) {
      state.recommendations = action.payload;
    },
    setAnalytics(state, action: PayloadAction<AIAnalytics>) {
      state.analytics = action.payload;
      if (action.payload.insights) {
        state.insights = action.payload.insights;
      }
      if (action.payload.recommendations) {
        state.recommendations = action.payload.recommendations;
      }
      if (action.payload.usage) {
        state.usage = action.payload.usage;
      }
      if (action.payload.routing) {
        state.routing = action.payload.routing;
      }
    },
    setUsage(state, action: PayloadAction<AIUsageSummary>) {
      state.usage = action.payload;
    },
    setRouting(state, action: PayloadAction<AIRouting>) {
      state.routing = action.payload;
    },
    clearError(state) {
      state.error = null;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(sendMessage.pending, (state) => {
        state.sending = true;
        state.error = null;
      })
      .addCase(sendMessage.fulfilled, (state) => {
        state.sending = false;
      })
      .addCase(sendMessage.rejected, (state, action) => {
        state.sending = false;
        state.error = action.payload as string;
      })
      .addCase(fetchAIAnalytics.pending, (state) => {
        state.loading = true;
      })
      .addCase(fetchAIAnalytics.fulfilled, (state, action) => {
        state.loading = false;
        state.analytics = action.payload;
        state.insights = action.payload.insights;
        state.recommendations = action.payload.recommendations;
        state.usage = action.payload.usage;
        state.routing = action.payload.routing;
      })
      .addCase(fetchAIAnalytics.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload as string;
      })
      .addCase(fetchConversations.fulfilled, (state, action) => {
        state.conversations = action.payload;
      })
      .addCase(fetchConversation.fulfilled, (state, action) => {
        state.messagesByConversation[action.payload.conversation.id] = action.payload.messages;
      })
      .addCase(fetchMemories.fulfilled, (state, action) => {
        state.memories = action.payload;
      })
      .addCase(fetchInsights.fulfilled, (state, action) => {
        state.insights = action.payload;
      })
      .addCase(fetchRecommendations.fulfilled, (state, action) => {
        state.recommendations = action.payload;
      })
      .addCase(fetchUsage.fulfilled, (state, action) => {
        state.usage = action.payload;
      });
  },
});

export const {
  setConversations,
  upsertConversation,
  removeConversation,
  setMessages,
  appendMessages,
  setMemories,
  addMemory,
  removeMemory,
  setInsights,
  setRecommendations,
  setAnalytics,
  setUsage,
  setRouting,
  clearError,
} = aiSlice.actions;

export default aiSlice.reducer;
