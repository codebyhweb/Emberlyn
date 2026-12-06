import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { engagementApi, notificationsApi, schedulerApi } from '../../api/notifications';
import { getErrorMessage } from '../../api/client';
import {
  AppNotification,
  EngagementNudge,
  EngagementStreak,
  EngagementSummary,
  ScheduleReminder,
} from '../../types/notifications';

interface NotificationState {
  notifications: AppNotification[];
  unreadCount: number;
  categories: string[];
  activeCategory: string;
  streaks: EngagementStreak[];
  summary: EngagementSummary | null;
  nudges: EngagementNudge[];
  reminders: ScheduleReminder[];
  preferences: Record<string, Record<string, boolean>>;
  loading: boolean;
  error: string | null;
}

const initialState: NotificationState = {
  notifications: [],
  unreadCount: 0,
  categories: [],
  activeCategory: 'all',
  streaks: [],
  summary: null,
  nudges: [],
  reminders: [],
  preferences: {},
  loading: false,
  error: null,
};

export const fetchNotifications = createAsyncThunk(
  'notifications/list',
  async (params: { category?: string } = {}, { rejectWithValue }) => {
    try {
      const res = await notificationsApi.list({ ...params, limit: 100 });
      return res;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchUnreadCount = createAsyncThunk('notifications/unread', async (_, { rejectWithValue }) => {
  try {
    const res = await notificationsApi.unreadCount();
    return res.unread_count;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const markNotificationRead = createAsyncThunk(
  'notifications/markRead',
  async (id: number, { dispatch, rejectWithValue }) => {
    try {
      await notificationsApi.markRead(id);
      dispatch(markReadLocal(id));
      dispatch(fetchUnreadCount());
      return id;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const markAllNotificationsRead = createAsyncThunk('notifications/markAll', async (_, { dispatch, rejectWithValue }) => {
  try {
    await notificationsApi.markRead();
    dispatch(markAllLocal());
    dispatch(fetchUnreadCount());
    return true;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const deleteNotification = createAsyncThunk(
  'notifications/delete',
  async (id: number, { dispatch, rejectWithValue }) => {
    try {
      await notificationsApi.remove(id);
      dispatch(removeNotificationLocal(id));
      dispatch(fetchUnreadCount());
      return id;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchEngagementSummary = createAsyncThunk('engagement/summary', async (_, { rejectWithValue }) => {
  try {
    return await engagementApi.summary();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchEngagementNudges = createAsyncThunk('engagement/nudges', async (_, { rejectWithValue }) => {
  try {
    const res = await engagementApi.nudges();
    return res.nudges;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchReminders = createAsyncThunk('schedule/list', async (_, { rejectWithValue }) => {
  try {
    const res = await schedulerApi.list();
    return res.reminders;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createReminder = createAsyncThunk(
  'schedule/create',
  async (payload: { reminder_type: string; title: string; message?: string; scheduled_at: string }, { dispatch, rejectWithValue }) => {
    try {
      const res = await schedulerApi.create(payload);
      dispatch(addReminder(res.reminder));
      return res.reminder;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const deleteReminder = createAsyncThunk('schedule/delete', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await schedulerApi.remove(id);
    dispatch(removeReminder(id));
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchPreferences = createAsyncThunk('notifications/preferences', async (_, { rejectWithValue }) => {
  try {
    const res = await notificationsApi.preferences();
    return res.preferences;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const updatePreference = createAsyncThunk(
  'notifications/updatePreference',
  async ({ category, channel, enabled }: { category: string; channel: string; enabled: boolean }, { dispatch, rejectWithValue }) => {
    try {
      await notificationsApi.updatePreference(category, channel, enabled);
      dispatch(setPreference({ category, channel, enabled }));
      return { category, channel, enabled };
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

const notificationSlice = createSlice({
  name: 'notifications',
  initialState,
  reducers: {
    setActiveCategory(state, action: PayloadAction<string>) {
      state.activeCategory = action.payload;
    },
    markReadLocal(state, action: PayloadAction<number>) {
      const n = state.notifications.find((x) => x.id === action.payload);
      if (n) {
        n.is_read = true;
      }
    },
    markAllLocal(state) {
      state.notifications = state.notifications.map((n) => ({ ...n, is_read: true }));
    },
    removeNotificationLocal(state, action: PayloadAction<number>) {
      state.notifications = state.notifications.filter((n) => n.id !== action.payload);
    },
    setUnreadCount(state, action: PayloadAction<number>) {
      state.unreadCount = action.payload;
    },
    setPreference(state, action: PayloadAction<{ category: string; channel: string; enabled: boolean }>) {
      const { category, channel, enabled } = action.payload;
      if (!state.preferences[category]) {
        state.preferences[category] = {};
      }
      state.preferences[category][channel] = enabled;
    },
    addReminder(state, action: PayloadAction<ScheduleReminder>) {
      state.reminders = [action.payload, ...state.reminders];
    },
    removeReminder(state, action: PayloadAction<number>) {
      state.reminders = state.reminders.filter((r) => r.id !== action.payload);
    },
    clearError(state) {
      state.error = null;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchNotifications.pending, (state) => {
        state.loading = true;
      })
      .addCase(fetchNotifications.fulfilled, (state, action) => {
        state.loading = false;
        state.notifications = action.payload.notifications;
        state.unreadCount = action.payload.unread_count;
        state.categories = action.payload.categories;
      })
      .addCase(fetchNotifications.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload as string;
      })
      .addCase(fetchUnreadCount.fulfilled, (state, action) => {
        state.unreadCount = action.payload;
      })
      .addCase(fetchEngagementSummary.fulfilled, (state, action) => {
        state.summary = action.payload;
        state.streaks = action.payload.streaks;
      })
      .addCase(fetchEngagementNudges.fulfilled, (state, action) => {
        state.nudges = action.payload;
      })
      .addCase(fetchReminders.fulfilled, (state, action) => {
        state.reminders = action.payload;
      })
      .addCase(fetchPreferences.fulfilled, (state, action) => {
        state.preferences = action.payload;
      });
  },
});

export const {
  setActiveCategory,
  markReadLocal,
  markAllLocal,
  removeNotificationLocal,
  setUnreadCount,
  setPreference,
  addReminder,
  removeReminder,
  clearError,
} = notificationSlice.actions;

export default notificationSlice.reducer;
