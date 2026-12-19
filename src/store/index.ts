import { configureStore } from '@reduxjs/toolkit';
import aiReducer from './slices/aiSlice';
import authReducer from './slices/authSlice';
import chatReducer from './slices/chatSlice';
import financeReducer from './slices/financeSlice';
import monetizationReducer from './slices/monetizationSlice';
import momentsReducer from './slices/momentsSlice';
import notificationReducer from './slices/notificationSlice';
import plannerReducer from './slices/plannerSlice';
import uiReducer from './slices/uiSlice';
import vaultReducer from './slices/vaultSlice';
import wellnessReducer from './slices/wellnessSlice';

export const store = configureStore({
  reducer: {
    auth: authReducer,
    chat: chatReducer,
    moments: momentsReducer,
    wellness: wellnessReducer,
    planner: plannerReducer,
    finance: financeReducer,
    ai: aiReducer,
    vault: vaultReducer,
    notifications: notificationReducer,
    monetization: monetizationReducer,
    ui: uiReducer,
  },
});

export type RootState = ReturnType<typeof store.getState>;
export type AppDispatch = typeof store.dispatch;
