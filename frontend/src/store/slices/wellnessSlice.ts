import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { wellnessApi } from '../../api/wellness';
import { getErrorMessage } from '../../api/client';
import {
  Checkin,
  Mood,
  MoodCatalog,
  MOOD_CATALOG,
  RelationshipInsight,
  ScoreResponse,
  StreakInfo,
} from '../../types/wellness';

interface WellnessState {
  todayMood: Mood | null;
  partnerMood: Mood | null;
  catalog: MoodCatalog;
  moods: Mood[];
  partnerMoods: Mood[];
  checkins: Checkin[];
  score: ScoreResponse | null;
  scoreHistory: { date: string; score: number }[];
  insights: RelationshipInsight[];
  loading: boolean;
  error: string | null;
}

const initialState: WellnessState = {
  todayMood: null,
  partnerMood: null,
  catalog: MOOD_CATALOG,
  moods: [],
  partnerMoods: [],
  checkins: [],
  score: null,
  scoreHistory: [],
  insights: [],
  loading: false,
  error: null,
};

export const fetchToday = createAsyncThunk('wellness/fetchToday', async (_, { rejectWithValue }) => {
  try {
    return await wellnessApi.today();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchMoodHistory = createAsyncThunk(
  'wellness/fetchMoodHistory',
  async (days = 30, { rejectWithValue }) => {
    try {
      return await wellnessApi.moodHistory({ days });
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const createMoodCheckin = createAsyncThunk(
  'wellness/createMoodCheckin',
  async (payload: { mood_type: string; intensity: number; note?: string; is_private?: boolean }, { dispatch, rejectWithValue }) => {
    try {
      const res = await wellnessApi.checkin(payload);
      dispatch(setTodayMood(res.mood));
      dispatch(fetchScore());
      return res.mood;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const createCheckin = createAsyncThunk(
  'wellness/createCheckin',
  async (payload: { connection_score?: number; gratitude_note?: string; support_request?: string; is_private?: boolean }, { dispatch, rejectWithValue }) => {
    try {
      const res = await wellnessApi.createCheckin(payload);
      dispatch(fetchScore());
      return res.checkin;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchCheckins = createAsyncThunk('wellness/fetchCheckins', async (days = 30, { rejectWithValue }) => {
  try {
    const res = await wellnessApi.checkinHistory(days);
    return res.checkins;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchScore = createAsyncThunk('wellness/fetchScore', async (_, { rejectWithValue }) => {
  try {
    return await wellnessApi.score();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchScoreHistory = createAsyncThunk(
  'wellness/fetchScoreHistory',
  async (days = 30, { rejectWithValue }) => {
    try {
      const res = await wellnessApi.scoreHistory(days);
      return res.scores;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchInsights = createAsyncThunk('wellness/fetchInsights', async (_, { rejectWithValue }) => {
  try {
    const res = await wellnessApi.insightsLatest();
    return res.insights;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

const wellnessSlice = createSlice({
  name: 'wellness',
  initialState,
  reducers: {
    setTodayMood(state, action: PayloadAction<Mood>) {
      state.todayMood = action.payload;
      state.moods = [
        action.payload,
        ...state.moods.filter((m) => m.mood_date !== action.payload.mood_date),
      ];
    },
    setPartnerMood(state, action: PayloadAction<Mood | null>) {
      state.partnerMood = action.payload;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchToday.pending, (state) => {
        state.loading = true;
      })
      .addCase(fetchToday.fulfilled, (state, action) => {
        state.loading = false;
        state.todayMood = action.payload.mood;
        state.partnerMood = action.payload.partner_mood;
        state.catalog = { ...MOOD_CATALOG, ...action.payload.catalog };
      })
      .addCase(fetchToday.rejected, (state, action) => {
        state.loading = false;
        state.error = typeof action.payload === 'string' ? action.payload : 'Could not load wellness data.';
      })
      .addCase(fetchMoodHistory.fulfilled, (state, action) => {
        state.moods = action.payload.moods;
        state.partnerMoods = action.payload.partner_moods;
        state.catalog = { ...MOOD_CATALOG, ...action.payload.catalog };
      })
      .addCase(fetchCheckins.fulfilled, (state, action) => {
        state.checkins = action.payload;
      })
      .addCase(fetchScore.fulfilled, (state, action) => {
        state.score = action.payload;
      })
      .addCase(fetchScoreHistory.fulfilled, (state, action) => {
        state.scoreHistory = action.payload;
      })
      .addCase(fetchInsights.fulfilled, (state, action) => {
        state.insights = action.payload;
      });
  },
});

export const { setTodayMood, setPartnerMood } = wellnessSlice.actions;
export default wellnessSlice.reducer;
