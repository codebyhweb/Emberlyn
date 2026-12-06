import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { folderApi, vaultApi, vaultSecurityApi } from '../../api/vault';
import { getErrorMessage } from '../../api/client';
import VaultTokenStorage from '../../services/VaultTokenStorage';
import { VaultFolder, VaultItem, VaultLog, VaultStats } from '../../types/vault';

interface VaultState {
  folders: VaultFolder[];
  items: VaultItem[];
  stats: VaultStats | null;
  logs: VaultLog[];
  hasPin: boolean | null;
  unlocked: boolean;
  tokenExpiresAt: number | null;
  loading: boolean;
  uploading: boolean;
  sending: boolean;
  error: string | null;
}

const initialState: VaultState = {
  folders: [],
  items: [],
  stats: null,
  logs: [],
  hasPin: null,
  unlocked: false,
  tokenExpiresAt: null,
  loading: false,
  uploading: false,
  sending: false,
  error: null,
};

export const fetchVault = createAsyncThunk(
  'vault/list',
  async (params: { folder_id?: number; type?: string } = {}, { rejectWithValue }) => {
    try {
      return await vaultApi.list(params);
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchLogs = createAsyncThunk('vault/logs', async (_, { rejectWithValue }) => {
  try {
    const res = await vaultApi.logs(100);
    return res.logs;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const uploadVaultItem = createAsyncThunk('vault/upload', async (form: FormData, { dispatch, rejectWithValue }) => {
  try {
    const res = await vaultApi.upload(form);
    dispatch(addItem(res.item));
    return res.item;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const updateVaultItem = createAsyncThunk(
  'vault/updateItem',
  async ({ id, payload }: { id: number; payload: Record<string, unknown> }, { dispatch, rejectWithValue }) => {
    try {
      const res = await vaultApi.update(id, payload);
      dispatch(upsertItem(res.item));
      return res.item;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const deleteVaultItem = createAsyncThunk('vault/deleteItem', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await vaultApi.remove(id);
    dispatch(removeItem(id));
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createFolder = createAsyncThunk(
  'vault/createFolder',
  async (payload: { name: string; description?: string; is_locked?: boolean }, { dispatch, rejectWithValue }) => {
    try {
      const res = await folderApi.create(payload);
      dispatch(addFolder(res.folder));
      return res.folder;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchPinStatus = createAsyncThunk('vault/pinStatus', async (_, { rejectWithValue }) => {
  try {
    const res = await vaultSecurityApi.pinStatus();
    return res.has_pin;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const setVaultPin = createAsyncThunk('vault/setPin', async (pin: string, { rejectWithValue }) => {
  try {
    await vaultSecurityApi.setPin(pin);
    return true;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const unlockVault = createAsyncThunk('vault/unlock', async (pin: string, { dispatch, rejectWithValue }) => {
  try {
    const res = await vaultSecurityApi.unlock(pin);
    await VaultTokenStorage.setToken(res.token, res.expires_in);
    dispatch(setUnlocked(true));
    return res;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const lockVault = createAsyncThunk('vault/lock', async (_, { dispatch, rejectWithValue }) => {
  try {
    await vaultSecurityApi.lock();
    await VaultTokenStorage.clear();
    dispatch(setUnlocked(false));
    return true;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

const vaultSlice = createSlice({
  name: 'vault',
  initialState,
  reducers: {
    setVault(state, action: PayloadAction<{ folders: VaultFolder[]; items: VaultItem[]; stats: VaultStats }>) {
      state.folders = action.payload.folders;
      state.items = action.payload.items;
      state.stats = action.payload.stats;
    },
    setFolders(state, action: PayloadAction<VaultFolder[]>) {
      state.folders = action.payload;
    },
    addFolder(state, action: PayloadAction<VaultFolder>) {
      state.folders = [action.payload, ...state.folders];
    },
    removeFolder(state, action: PayloadAction<number>) {
      state.folders = state.folders.filter((f) => f.id !== action.payload);
    },
    addItem(state, action: PayloadAction<VaultItem>) {
      state.items = [action.payload, ...state.items.filter((i) => i.id !== action.payload.id)];
      if (state.stats) {
        state.stats.total_items += 1;
        if (action.payload.is_locked) state.stats.locked_items += 1;
      }
    },
    upsertItem(state, action: PayloadAction<VaultItem>) {
      const incoming = action.payload;
      state.items = state.items.map((i) => (i.id === incoming.id ? incoming : i));
      if (!state.items.some((i) => i.id === incoming.id)) {
        state.items.push(incoming);
      }
    },
    removeItem(state, action: PayloadAction<number>) {
      state.items = state.items.filter((i) => i.id !== action.payload);
      if (state.stats) state.stats.total_items = Math.max(0, state.stats.total_items - 1);
    },
    setLogs(state, action: PayloadAction<VaultLog[]>) {
      state.logs = action.payload;
    },
    setHasPin(state, action: PayloadAction<boolean>) {
      state.hasPin = action.payload;
    },
    setUnlocked(state, action: PayloadAction<boolean>) {
      state.unlocked = action.payload;
    },
    setTokenExpiry(state, action: PayloadAction<number | null>) {
      state.tokenExpiresAt = action.payload;
    },
    clearError(state) {
      state.error = null;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchVault.pending, (state) => {
        state.loading = true;
      })
      .addCase(fetchVault.fulfilled, (state, action) => {
        state.loading = false;
        state.folders = action.payload.folders;
        state.items = action.payload.items;
        state.stats = action.payload.stats;
      })
      .addCase(fetchVault.rejected, (state, action) => {
        state.loading = false;
        state.error = action.payload as string;
      })
      .addCase(fetchLogs.fulfilled, (state, action) => {
        state.logs = action.payload;
      })
      .addCase(uploadVaultItem.pending, (state) => {
        state.uploading = true;
        state.error = null;
      })
      .addCase(uploadVaultItem.fulfilled, (state) => {
        state.uploading = false;
      })
      .addCase(uploadVaultItem.rejected, (state, action) => {
        state.uploading = false;
        state.error = action.payload as string;
      })
      .addCase(fetchPinStatus.fulfilled, (state, action) => {
        state.hasPin = action.payload;
      })
      .addCase(setVaultPin.fulfilled, (state) => {
        state.hasPin = true;
      })
      .addCase(unlockVault.rejected, (state, action) => {
        state.error = action.payload as string;
      })
      .addCase(lockVault.fulfilled, (state) => {
        state.unlocked = false;
      });
  },
});

export const {
  setVault,
  setFolders,
  addFolder,
  removeFolder,
  addItem,
  upsertItem,
  removeItem,
  setLogs,
  setHasPin,
  setUnlocked,
  setTokenExpiry,
  clearError,
} = vaultSlice.actions;

export default vaultSlice.reducer;
