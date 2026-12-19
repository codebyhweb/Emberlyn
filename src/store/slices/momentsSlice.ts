import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { collectionsApi, momentsApi } from '../../api/moments';
import { getErrorMessage } from '../../api/client';
import type { RootState } from '../index';
import {
  Moment,
  MomentCollection,
  MomentComment,
  MomentMedia,
  MomentPayload,
} from '../../types/moments';

interface Highlights {
  recent: Moment[];
  top_liked: Moment[];
  top_commented: Moment[];
}

interface MomentsState {
  moments: Moment[];
  highlights: Highlights;
  collections: MomentCollection[];
  currentMoment: Moment | null;
  comments: MomentComment[];
  loading: boolean;
  loadingMore: boolean;
  hasMore: boolean;
  nextCursor: { before_date: string; before_id: number } | null;
  view: string;
  viewParams: Record<string, unknown>;
  error: string | null;
}

const emptyHighlights: Highlights = { recent: [], top_liked: [], top_commented: [] };

const initialState: MomentsState = {
  moments: [],
  highlights: emptyHighlights,
  collections: [],
  currentMoment: null,
  comments: [],
  loading: false,
  loadingMore: false,
  hasMore: false,
  nextCursor: null,
  view: 'timeline',
  viewParams: {},
  error: null,
};

export const fetchMoments = createAsyncThunk(
  'moments/fetch',
  async (
    params: { view?: string; year?: number; month?: number; collectionId?: number } = {},
    { rejectWithValue },
  ) => {
    try {
      return {
        result: await momentsApi.list({
          view: params.view ?? 'timeline',
          year: params.year,
          month: params.month,
          collection_id: params.collectionId,
          limit: 20,
        }),
        params,
      };
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const loadMoreMoments = createAsyncThunk('moments/loadMore', async (_, { getState, rejectWithValue }) => {
  const state = getState() as RootState;
  const cursor = state.moments.nextCursor;
  if (!cursor) {
    return { moments: [], has_more: false, next_cursor: null };
  }
  try {
    return await momentsApi.list({
      ...state.moments.viewParams,
      before_date: cursor.before_date,
      before_id: cursor.before_id,
      limit: 20,
    });
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchHighlights = createAsyncThunk('moments/fetchHighlights', async (_, { rejectWithValue }) => {
  try {
    return await momentsApi.highlights();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchCollections = createAsyncThunk('moments/fetchCollections', async (_, { rejectWithValue }) => {
  try {
    const res = await collectionsApi.list();
    return res.collections;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createMoment = createAsyncThunk(
  'moments/create',
  async (payload: MomentPayload, { dispatch, rejectWithValue }) => {
    try {
      const res = await momentsApi.create(payload);
      dispatch(prependMoment(res.moment));
      return res.moment;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const uploadMedia = createAsyncThunk(
  'moments/uploadMedia',
  async (
    params: { momentId: number; file: { uri: string; name: string; type: string }; sortOrder: number },
    { dispatch, rejectWithValue },
  ) => {
    try {
      const res = await momentsApi.upload(params.file, params.momentId, params.sortOrder);
      dispatch(appendMedia({ momentId: params.momentId, media: res.media }));
      return res.media;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchMomentDetails = createAsyncThunk(
  'moments/details',
  async (id: number, { rejectWithValue }) => {
    try {
      return await momentsApi.details(id);
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const updateMoment = createAsyncThunk(
  'moments/update',
  async ({ id, payload }: { id: number; payload: MomentPayload }, { dispatch, rejectWithValue }) => {
    try {
      const res = await momentsApi.update(id, payload);
      dispatch(upsertMoment(res.moment));
      return res.moment;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const deleteMoment = createAsyncThunk('moments/delete', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await momentsApi.remove(id);
    dispatch(removeMoment(id));
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const toggleReaction = createAsyncThunk(
  'moments/toggleReaction',
  async (
    params: { momentId: number; reactionType: string },
    { getState, dispatch, rejectWithValue },
  ) => {
    const state = getState() as RootState;
    const moment =
      state.moments.moments.find((m) => m.id === params.momentId) ?? state.moments.currentMoment;
    const previous = moment?.my_reaction ?? null;
    const target = previous === params.reactionType ? null : params.reactionType;
    const delta = target ? (previous ? 0 : 1) : previous ? -1 : 0;

    // Optimistic update, rolled back on failure.
    dispatch(setMomentReaction({ momentId: params.momentId, myReaction: target, delta }));
    try {
      if (target === null) {
        await momentsApi.unreact(params.momentId);
      } else {
        await momentsApi.react(params.momentId, target);
      }
    } catch (error) {
      dispatch(setMomentReaction({ momentId: params.momentId, myReaction: previous, delta: 0 }));
      return rejectWithValue(getErrorMessage(error));
    }
    return target;
  },
);

export const fetchComments = createAsyncThunk('moments/fetchComments', async (momentId: number, { rejectWithValue }) => {
  try {
    const res = await momentsApi.comments(momentId);
    return res.comments;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const addComment = createAsyncThunk(
  'moments/addComment',
  async ({ momentId, comment }: { momentId: number; comment: string }, { dispatch, rejectWithValue }) => {
    try {
      const res = await momentsApi.comment(momentId, comment);
      dispatch(appendComment(res.comment));
      dispatch(incrementCommentCount(momentId));
      return res.comment;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const deleteComment = createAsyncThunk(
  'moments/deleteComment',
  async ({ momentId, commentId }: { momentId: number; commentId: number }, { dispatch, rejectWithValue }) => {
    try {
      await momentsApi.deleteComment(commentId);
      dispatch(removeComment(commentId));
      dispatch(decrementCommentCount(momentId));
      return commentId;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const createCollection = createAsyncThunk(
  'moments/createCollection',
  async (payload: { title: string; description?: string }, { dispatch, rejectWithValue }) => {
    try {
      const res = await collectionsApi.create(payload);
      dispatch(appendCollection(res.collection));
      return res.collection;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const deleteCollection = createAsyncThunk('moments/deleteCollection', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await collectionsApi.remove(id);
    dispatch(removeCollection(id));
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const addToCollection = createAsyncThunk(
  'moments/addToCollection',
  async ({ collectionId, momentId }: { collectionId: number; momentId: number }, { dispatch, rejectWithValue }) => {
    try {
      await collectionsApi.addMoment(collectionId, momentId);
      dispatch(addCollectionLink({ collectionId, momentId }));
      return true;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const removeFromCollection = createAsyncThunk(
  'moments/removeFromCollection',
  async ({ collectionId, momentId }: { collectionId: number; momentId: number }, { dispatch, rejectWithValue }) => {
    try {
      await collectionsApi.removeMoment(collectionId, momentId);
      dispatch(removeCollectionLink({ collectionId, momentId }));
      return true;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

const momentsSlice = createSlice({
  name: 'moments',
  initialState,
  reducers: {
    prependMoment(state, action: PayloadAction<Moment>) {
      state.moments = [action.payload, ...state.moments.filter((m) => m.id !== action.payload.id)];
    },
    upsertMoment(state, action: PayloadAction<Moment>) {
      const incoming = action.payload;
      state.moments = state.moments.map((m) => (m.id === incoming.id ? incoming : m));
      if (state.currentMoment?.id === incoming.id) {
        state.currentMoment = { ...state.currentMoment, ...incoming };
      }
    },
    removeMoment(state, action: PayloadAction<number>) {
      state.moments = state.moments.filter((m) => m.id !== action.payload);
      if (state.currentMoment?.id === action.payload) {
        state.currentMoment = null;
      }
    },
    appendMedia(state, action: PayloadAction<{ momentId: number; media: MomentMedia }>) {
      const { momentId, media } = action.payload;
      const apply = (m: Moment) => (m.id === momentId ? { ...m, media: [...m.media, media] } : m);
      state.moments = state.moments.map(apply);
      if (state.currentMoment?.id === momentId) {
        state.currentMoment = apply(state.currentMoment);
      }
    },
    setMomentReaction(state, action: PayloadAction<{ momentId: number; myReaction: string | null; delta: number }>) {
      const { momentId, myReaction, delta } = action.payload;
      const apply = (m: Moment): Moment =>
        m.id === momentId
          ? { ...m, my_reaction: myReaction, reaction_count: Math.max(0, m.reaction_count + delta) }
          : m;
      state.moments = state.moments.map(apply);
      if (state.currentMoment?.id === momentId) {
        state.currentMoment = apply(state.currentMoment);
      }
    },
    incrementCommentCount(state, action: PayloadAction<number>) {
      const apply = (m: Moment): Moment =>
        m.id === action.payload ? { ...m, comment_count: m.comment_count + 1 } : m;
      state.moments = state.moments.map(apply);
      if (state.currentMoment?.id === action.payload) {
        state.currentMoment = apply(state.currentMoment);
      }
    },
    decrementCommentCount(state, action: PayloadAction<number>) {
      const apply = (m: Moment): Moment =>
        m.id === action.payload ? { ...m, comment_count: Math.max(0, m.comment_count - 1) } : m;
      state.moments = state.moments.map(apply);
      if (state.currentMoment?.id === action.payload) {
        state.currentMoment = apply(state.currentMoment);
      }
    },
    appendComment(state, action: PayloadAction<MomentComment>) {
      state.comments = [...state.comments, action.payload];
    },
    removeComment(state, action: PayloadAction<number>) {
      state.comments = state.comments.filter((c) => c.id !== action.payload);
    },
    appendCollection(state, action: PayloadAction<MomentCollection>) {
      state.collections = [action.payload, ...state.collections.filter((c) => c.id !== action.payload.id)];
    },
    removeCollection(state, action: PayloadAction<number>) {
      state.collections = state.collections.filter((c) => c.id !== action.payload);
    },
    addCollectionLink(state, action: PayloadAction<{ collectionId: number; momentId: number }>) {
      const { collectionId, momentId } = action.payload;
      const collection = state.collections.find((c) => c.id === collectionId);
      if (!collection) {
        return;
      }
      const apply = (m: Moment): Moment =>
        m.id === momentId && !m.collections.some((c) => c.id === collectionId)
          ? { ...m, collections: [...m.collections, { id: collection.id, title: collection.title }] }
          : m;
      state.moments = state.moments.map(apply);
      if (state.currentMoment?.id === momentId) {
        state.currentMoment = apply(state.currentMoment);
      }
    },
    removeCollectionLink(state, action: PayloadAction<{ collectionId: number; momentId: number }>) {
      const { collectionId, momentId } = action.payload;
      const apply = (m: Moment): Moment =>
        m.id === momentId ? { ...m, collections: m.collections.filter((c) => c.id !== collectionId) } : m;
      state.moments = state.moments.map(apply);
      if (state.currentMoment?.id === momentId) {
        state.currentMoment = apply(state.currentMoment);
      }
    },
    clearMoments(state) {
      state.currentMoment = null;
      state.comments = [];
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchMoments.pending, (state) => {
        state.loading = true;
        state.error = null;
      })
      .addCase(fetchMoments.fulfilled, (state, action) => {
        state.loading = false;
        state.view = action.payload.params.view ?? 'timeline';
        state.viewParams = { ...action.payload.params };
        state.moments = action.payload.result.moments;
        state.hasMore = action.payload.result.has_more;
        state.nextCursor = action.payload.result.next_cursor;
      })
      .addCase(fetchMoments.rejected, (state, action) => {
        state.loading = false;
        state.error = typeof action.payload === 'string' ? action.payload : 'Could not load memories.';
      })
      .addCase(loadMoreMoments.pending, (state) => {
        state.loadingMore = true;
      })
      .addCase(loadMoreMoments.fulfilled, (state, action) => {
        state.loadingMore = false;
        const existing = new Set(state.moments.map((m) => m.id));
        const fresh = action.payload.moments.filter((m) => !existing.has(m.id));
        state.moments = [...state.moments, ...fresh];
        state.hasMore = action.payload.has_more;
        state.nextCursor = action.payload.next_cursor;
      })
      .addCase(loadMoreMoments.rejected, (state) => {
        state.loadingMore = false;
      })
      .addCase(fetchHighlights.fulfilled, (state, action) => {
        state.highlights = action.payload;
      })
      .addCase(fetchCollections.fulfilled, (state, action) => {
        state.collections = action.payload;
      })
      .addCase(fetchMomentDetails.fulfilled, (state, action) => {
        state.currentMoment = action.payload.moment;
        state.comments = action.payload.comments;
      })
      .addCase(fetchMomentDetails.rejected, (state) => {
        state.currentMoment = null;
      })
      .addCase(fetchComments.fulfilled, (state, action) => {
        state.comments = action.payload;
      });
  },
});

export const {
  prependMoment,
  upsertMoment,
  removeMoment,
  appendMedia,
  setMomentReaction,
  incrementCommentCount,
  decrementCommentCount,
  appendComment,
  removeComment,
  appendCollection,
  removeCollection,
  addCollectionLink,
  removeCollectionLink,
  clearMoments,
} = momentsSlice.actions;
export default momentsSlice.reducer;
