import { createSlice, PayloadAction } from '@reduxjs/toolkit';

export interface ToastMessage {
  id: number;
  type: 'error' | 'success';
  message: string;
}

export interface UiState {
  toasts: ToastMessage[];
}

const initialState: UiState = {
  toasts: [],
};

let nextToastId = 1;

const uiSlice = createSlice({
  name: 'ui',
  initialState,
  reducers: {
    showToast(state, action: PayloadAction<{ type: 'error' | 'success'; message: string }>) {
      state.toasts.push({ id: nextToastId++, ...action.payload });
    },
    dismissToast(state, action: PayloadAction<number>) {
      state.toasts = state.toasts.filter((toast) => toast.id !== action.payload);
    },
  },
});

export const { showToast, dismissToast } = uiSlice.actions;
export default uiSlice.reducer;
