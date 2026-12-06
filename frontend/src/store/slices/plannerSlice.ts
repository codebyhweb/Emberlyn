import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { bucketApi, eventsApi, goalsApi, habitsApi, plannerApi, tasksApi } from '../../api/planner';
import { getErrorMessage } from '../../api/client';
import {
  BucketItem,
  CalendarEvent,
  CoupleStats,
  Goal,
  Habit,
  PlannerDashboard,
  Task,
} from '../../types/planner';

interface PlannerState {
  dashboard: PlannerDashboard | null;
  tasks: Task[];
  events: CalendarEvent[];
  goals: Goal[];
  bucketItems: BucketItem[];
  habits: Habit[];
  loading: boolean;
  error: string | null;
}

const initialState: PlannerState = {
  dashboard: null,
  tasks: [],
  events: [],
  goals: [],
  bucketItems: [],
  habits: [],
  loading: false,
  error: null,
};

export const fetchDashboard = createAsyncThunk('planner/dashboard', async (_, { rejectWithValue }) => {
  try {
    return await plannerApi.dashboard();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchTasks = createAsyncThunk('planner/tasks', async (params: Record<string, unknown> = {}, { rejectWithValue }) => {
  try {
    const res = await tasksApi.list(params);
    return res.tasks;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createTask = createAsyncThunk('planner/createTask', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await tasksApi.create(payload);
    dispatch(addTask(res.task));
    return res.task;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const updateTask = createAsyncThunk(
  'planner/updateTask',
  async ({ id, payload }: { id: number; payload: Record<string, unknown> }, { dispatch, rejectWithValue }) => {
    try {
      const res = await tasksApi.update(id, payload);
      dispatch(upsertTask(res.task));
      return res.task;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const deleteTask = createAsyncThunk('planner/deleteTask', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await tasksApi.remove(id);
    dispatch(removeTask(id));
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const completeTask = createAsyncThunk('planner/completeTask', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    const res = await tasksApi.complete(id);
    dispatch(upsertTask(res.task));
    dispatch(fetchDashboard());
    return res;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchEvents = createAsyncThunk('planner/events', async (params: { from?: string; to?: string } = {}, { rejectWithValue }) => {
  try {
    const res = await eventsApi.list(params);
    return res.events;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createEvent = createAsyncThunk('planner/createEvent', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await eventsApi.create(payload);
    dispatch(addEvent(res.event));
    return res.event;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const deleteEvent = createAsyncThunk('planner/deleteEvent', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await eventsApi.remove(id);
    dispatch(removeEvent(id));
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchGoals = createAsyncThunk('planner/goals', async (status = 'all', { rejectWithValue }) => {
  try {
    const res = await goalsApi.list(status);
    return res.goals;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createGoal = createAsyncThunk('planner/createGoal', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await goalsApi.create(payload);
    dispatch(upsertGoal(res.goal));
    return res.goal;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const goalProgress = createAsyncThunk(
  'planner/goalProgress',
  async ({ id, currentValue }: { id: number; currentValue: number }, { dispatch, rejectWithValue }) => {
    try {
      const res = await goalsApi.progress(id, currentValue);
      dispatch(upsertGoal(res.goal));
      dispatch(fetchDashboard());
      return res;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchBucket = createAsyncThunk('planner/bucket', async (_, { rejectWithValue }) => {
  try {
    const res = await bucketApi.list();
    return res.items;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createBucketItem = createAsyncThunk('planner/createBucket', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await bucketApi.create(payload);
    dispatch(upsertBucketItem(res.item));
    return res.item;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const completeBucketItem = createAsyncThunk(
  'planner/completeBucket',
  async ({ id, note }: { id: number; note?: string }, { dispatch, rejectWithValue }) => {
    try {
      const res = await bucketApi.complete(id, note);
      dispatch(upsertBucketItem(res.item));
      dispatch(fetchDashboard());
      return res.item;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchHabits = createAsyncThunk('planner/habits', async (_, { rejectWithValue }) => {
  try {
    const res = await habitsApi.list();
    return res.habits;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createHabit = createAsyncThunk('planner/createHabit', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await habitsApi.create(payload);
    dispatch(upsertHabit(res.habit));
    return res.habit;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const logHabit = createAsyncThunk(
  'planner/logHabit',
  async ({ id, completed }: { id: number; completed: boolean }, { dispatch, rejectWithValue }) => {
    try {
      const res = await habitsApi.log(id, completed);
      dispatch(upsertHabit(res.habit));
      dispatch(fetchDashboard());
      return res.habit;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

const plannerSlice = createSlice({
  name: 'planner',
  initialState,
  reducers: {
    addTask(state, action: PayloadAction<Task>) {
      state.tasks = [action.payload, ...state.tasks.filter((t) => t.id !== action.payload.id)];
    },
    upsertTask(state, action: PayloadAction<Task>) {
      const incoming = action.payload;
      state.tasks = state.tasks.map((t) => (t.id === incoming.id ? incoming : t));
    },
    removeTask(state, action: PayloadAction<number>) {
      state.tasks = state.tasks.filter((t) => t.id !== action.payload);
    },
    addEvent(state, action: PayloadAction<CalendarEvent>) {
      state.events = [action.payload, ...state.events];
    },
    removeEvent(state, action: PayloadAction<number>) {
      state.events = state.events.filter((e) => e.id !== action.payload);
    },
    upsertGoal(state, action: PayloadAction<Goal>) {
      const incoming = action.payload;
      state.goals = state.goals.map((g) => (g.id === incoming.id ? incoming : g));
      if (!state.goals.some((g) => g.id === incoming.id)) {
        state.goals.push(incoming);
      }
    },
    upsertBucketItem(state, action: PayloadAction<BucketItem>) {
      const incoming = action.payload;
      state.bucketItems = state.bucketItems.map((b) => (b.id === incoming.id ? incoming : b));
      if (!state.bucketItems.some((b) => b.id === incoming.id)) {
        state.bucketItems.push(incoming);
      }
    },
    upsertHabit(state, action: PayloadAction<Habit>) {
      const incoming = action.payload;
      state.habits = state.habits.map((h) => (h.id === incoming.id ? incoming : h));
      if (!state.habits.some((h) => h.id === incoming.id)) {
        state.habits.push(incoming);
      }
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchDashboard.pending, (state) => {
        state.loading = true;
      })
      .addCase(fetchDashboard.fulfilled, (state, action) => {
        state.loading = false;
        state.dashboard = action.payload;
      })
      .addCase(fetchDashboard.rejected, (state, action) => {
        state.loading = false;
        state.error = typeof action.payload === 'string' ? action.payload : 'Could not load the planner.';
      })
      .addCase(fetchTasks.fulfilled, (state, action) => {
        state.tasks = action.payload;
      })
      .addCase(fetchEvents.fulfilled, (state, action) => {
        state.events = action.payload;
      })
      .addCase(fetchGoals.fulfilled, (state, action) => {
        state.goals = action.payload;
      })
      .addCase(fetchBucket.fulfilled, (state, action) => {
        state.bucketItems = action.payload;
      })
      .addCase(fetchHabits.fulfilled, (state, action) => {
        state.habits = action.payload;
      });
  },
});

export const { addTask, upsertTask, removeTask, addEvent, removeEvent, upsertGoal, upsertBucketItem, upsertHabit } =
  plannerSlice.actions;
export default plannerSlice.reducer;
