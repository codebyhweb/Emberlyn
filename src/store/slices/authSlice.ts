import { createAsyncThunk, createSlice } from '@reduxjs/toolkit';
import { authApi, CreateSpacePayload } from '../../api/auth';
import { spaceApi } from '../../api/space';
import { getErrorMessage } from '../../api/client';
import TokenStorage from '../../services/TokenStorage';
import { Pair, Space, User } from '../../types';

type AuthStatus = 'idle' | 'loading' | 'authenticated' | 'unauthenticated';

interface AuthState {
  user: User | null;
  spaces: Space[];
  activeSpaceId: number | null;
  pair: Pair | null;
  partner: User | null;
  token: string | null;
  status: AuthStatus;
  sessionChecked: boolean;
  error: string | null;
}

const initialState: AuthState = {
  user: null,
  spaces: [],
  activeSpaceId: null,
  pair: null,
  partner: null,
  token: null,
  status: 'idle',
  sessionChecked: false,
  error: null,
};

interface LoginPayload {
  email: string;
  password: string;
}

interface RegisterPayload {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
}

/**
 * Build the derived { pair, partner } from a user's space list + active id.
 * Existing screens read pair/partner, so we keep them in sync with the
 * active space without rewriting every screen.
 */
function deriveFromSpaces(spaces: Space[], activeId: number | null, userId: number): { pair: Pair | null; partner: User | null } {
  const active = activeId !== null ? spaces.find((s) => s.id === activeId) : null;
  if (!active) {
    return { pair: null, partner: null };
  }
  const pair: Pair | null = active.pair_id
    ? {
        id: active.pair_id,
        uuid: '',
        user_a_id: active.created_by,
        user_b_id: active.partner_id ?? 0,
        status: 'accepted',
        paired_at: null,
        created_at: active.created_at,
        updated_at: active.created_at,
      }
    : null;
  const partner: User | null =
    active.partner_id && active.partner_name
      ? {
          id: active.partner_id,
          uuid: '',
          name: active.partner_name,
          email: active.partner_email ?? '',
          status: 'active',
          invite_code: '',
          created_at: '',
        }
      : null;
  void userId;
  return { pair, partner };
}

/**
 * Apply a server payload ({ user, spaces }) to the store: pick the active
 * space (existing active if still present, else first) and derive pair/partner.
 */
function applyAuthPayload(
  state: AuthState,
  user: User,
  spaces: Space[],
): void {
  state.user = user;
  state.spaces = spaces;
  const stillActive = state.activeSpaceId !== null && spaces.some((s) => s.id === state.activeSpaceId);
  const activeId = stillActive ? state.activeSpaceId : spaces.length > 0 ? spaces[0].id : null;
  state.activeSpaceId = activeId;
  const derived = deriveFromSpaces(spaces, activeId, user.id);
  state.pair = derived.pair;
  state.partner = derived.partner;
}

export const login = createAsyncThunk(
  'auth/login',
  async (payload: LoginPayload, { rejectWithValue }) => {
    try {
      const response = await authApi.login(payload);
      await TokenStorage.setAccessToken(response.token);
      await TokenStorage.setSession({ user: response.user, spaces: response.spaces });
      return response;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const register = createAsyncThunk(
  'auth/register',
  async (payload: RegisterPayload, { rejectWithValue }) => {
    try {
      const response = await authApi.register(payload);
      await TokenStorage.setAccessToken(response.token);
      await TokenStorage.setSession({ user: response.user, spaces: response.spaces });
      return response;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

/**
 * Logged-in creator creates a new space.
 */
export const createSpace = createAsyncThunk(
  'auth/createSpace',
  async (payload: CreateSpacePayload, { rejectWithValue }) => {
    try {
      const response = await authApi.createSpace(payload);
      // Re-sync the cached session with the updated space list.
      const cached = await TokenStorage.getSession();
      if (cached) {
        await TokenStorage.setSession({ ...cached, spaces: response.spaces });
      }
      return response;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

/**
 * Logged-in joiner joins a space with the code.
 */
export const joinSpace = createAsyncThunk(
  'auth/joinSpace',
  async (inviteCode: string, { rejectWithValue }) => {
    try {
      const response = await authApi.joinSpace(inviteCode);
      const cached = await TokenStorage.getSession();
      if (cached) {
        await TokenStorage.setSession({ ...cached, spaces: response.spaces });
      }
      return response;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

/**
 * Update the active space's settings (name, anniversary date) — creator only.
 */
export const updateSpaceSettings = createAsyncThunk(
  'auth/updateSpaceSettings',
  async (payload: { space_id: number; name?: string; anniversary_date?: string }, { rejectWithValue }) => {
    try {
      const res = await spaceApi.updateSettings(payload);
      const cached = await TokenStorage.getSession();
      if (cached) {
        await TokenStorage.setSession({
          ...cached,
          spaces: cached.spaces.map((s) => (s.id === res.space.id ? { ...s, ...res.space } : s)),
        });
      }
      return res.space;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const restoreSession = createAsyncThunk('auth/restoreSession', async (_, { dispatch }) => {
  const token = await TokenStorage.getAccessToken();
  if (!token) {
    return { authenticated: false as const };
  }
  // Restore instantly from the cached snapshot (works offline / fast).
  const cached = await TokenStorage.getSession();
  if (cached) {
    dispatch(revalidateSession());
    return { authenticated: true as const, ...cached };
  }
  try {
    const me = await authApi.me();
    await TokenStorage.setSession(me);
    return { authenticated: true as const, ...me };
  } catch (error) {
    if (error instanceof Error && /401|unauthorized|not signed in/i.test(error.message)) {
      await TokenStorage.clear();
      return { authenticated: false as const };
    }
    // Transient network error — keep the token and try again next launch.
    return { authenticated: false as const };
  }
});

/**
 * Background revalidation after an optimistic restore: refresh the cached
 * session snapshot; if the token is invalid (401) log the user out.
 */
export const revalidateSession = createAsyncThunk('auth/revalidateSession', async (_, { dispatch }) => {
  try {
    const me = await authApi.me();
    await TokenStorage.setSession(me);
    dispatch(authSessionSynced(me));
  } catch (error) {
    if (error instanceof Error && /401|unauthorized|not signed in/i.test(error.message)) {
      await TokenStorage.clear();
      dispatch(authSessionExpired());
    }
  }
});

export const logout = createAsyncThunk('auth/logout', async () => {
  try {
    await authApi.logout();
  } catch {
    // Best-effort server-side revocation; always clear the local session.
  } finally {
    await TokenStorage.clear();
  }
});

const authSlice = createSlice({
  name: 'auth',
  initialState,
  reducers: {
    clearAuthError: (state) => {
      state.error = null;
    },
    /** Switch the active space (multi-space). */
    selectSpace: (state, action: { payload: number }) => {
      const spaces = state.spaces;
      const target = spaces.find((s) => s.id === action.payload) ?? null;
      state.activeSpaceId = target ? target.id : null;
      const derived = deriveFromSpaces(spaces, state.activeSpaceId, state.user?.id ?? 0);
      state.pair = derived.pair;
      state.partner = derived.partner;
    },
    authSessionSynced: (state, action: { payload: { user: User; spaces: Space[] } }) => {
      applyAuthPayload(state, action.payload.user, action.payload.spaces);
      state.status = 'authenticated';
      state.error = null;
    },
    authSessionExpired: (state) => {
      Object.assign(state, initialState);
      state.sessionChecked = true;
      state.status = 'unauthenticated';
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(login.pending, (state) => {
        state.status = 'loading';
        state.error = null;
      })
      .addCase(login.fulfilled, (state, action) => {
        state.token = action.payload.token;
        applyAuthPayload(state, action.payload.user, action.payload.spaces);
        state.status = 'authenticated';
        state.error = null;
      })
      .addCase(login.rejected, (state, action) => {
        state.status = 'unauthenticated';
        state.error = typeof action.payload === 'string' ? action.payload : 'Sign in failed.';
      })
      .addCase(register.pending, (state) => {
        state.status = 'loading';
        state.error = null;
      })
      .addCase(register.fulfilled, (state, action) => {
        state.token = action.payload.token;
        applyAuthPayload(state, action.payload.user, action.payload.spaces);
        state.status = 'authenticated';
        state.error = null;
      })
      .addCase(register.rejected, (state, action) => {
        state.status = 'unauthenticated';
        state.error = typeof action.payload === 'string' ? action.payload : 'Registration failed.';
      })
      .addCase(createSpace.fulfilled, (state, action) => {
        applyAuthPayload(state, state.user!, action.payload.spaces);
        // Activate the newly created space.
        state.activeSpaceId = action.payload.space.id;
        const derived = deriveFromSpaces(action.payload.spaces, state.activeSpaceId, state.user!.id);
        state.pair = derived.pair;
        state.partner = derived.partner;
        state.status = 'authenticated';
        state.error = null;
      })
      .addCase(joinSpace.fulfilled, (state, action) => {
        applyAuthPayload(state, state.user!, action.payload.spaces);
        // Activate the space just joined.
        state.activeSpaceId = action.payload.space.id;
        const derived = deriveFromSpaces(action.payload.spaces, state.activeSpaceId, state.user!.id);
        state.pair = derived.pair;
        state.partner = derived.partner;
        state.status = 'authenticated';
        state.error = null;
      })
      .addCase(createSpace.rejected, (state, action) => {
        state.status = 'authenticated';
        state.error = typeof action.payload === 'string' ? action.payload : 'Could not create the space.';
      })
      .addCase(joinSpace.rejected, (state, action) => {
        state.status = 'authenticated';
        state.error = typeof action.payload === 'string' ? action.payload : 'Could not join that space.';
      })
      .addCase(updateSpaceSettings.fulfilled, (state, action) => {
        const updated = action.payload as Space;
        state.spaces = state.spaces.map((s) => (s.id === updated.id ? { ...s, ...updated } : s));
        const derived = deriveFromSpaces(state.spaces, state.activeSpaceId, state.user?.id ?? 0);
        state.pair = derived.pair;
        state.partner = derived.partner;
        state.error = null;
      })
      .addCase(updateSpaceSettings.rejected, (state, action) => {
        state.error = typeof action.payload === 'string' ? action.payload : 'Could not update the space.';
      })
      .addCase(restoreSession.pending, (state) => {
        state.status = 'loading';
      })
      .addCase(restoreSession.fulfilled, (state, action) => {
        state.sessionChecked = true;
        if (action.payload.authenticated) {
          const { user, spaces } = action.payload as { user: User; spaces: Space[] };
          applyAuthPayload(state, user, spaces);
          state.status = 'authenticated';
        } else {
          state.status = 'unauthenticated';
        }
      })
      .addCase(restoreSession.rejected, (state) => {
        state.sessionChecked = true;
        state.status = 'unauthenticated';
      })
      .addCase(logout.fulfilled, (state) => {
        Object.assign(state, initialState);
        // After signing out we must land on Login/Onboarding, not the Splash
        // (Splash shows only while the session hasn't been checked yet).
        state.sessionChecked = true;
        state.status = 'unauthenticated';
      })
      .addCase(logout.rejected, (state) => {
        Object.assign(state, initialState);
        state.sessionChecked = true;
        state.status = 'unauthenticated';
      });
  },
});

export const { clearAuthError, authSessionSynced, authSessionExpired, selectSpace } = authSlice.actions;
export default authSlice.reducer;
