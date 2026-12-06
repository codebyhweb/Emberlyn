import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { analyticsApi, paymentApi, plansApi, referralApi, subscriptionApi } from '../../api/monetization';
import { getErrorMessage } from '../../api/client';
import {
  AnalyticsOverview,
  AnalyticsUsage,
  PaymentRecord,
  ReferralStatus,
  SubscriptionPlan,
  SubscriptionStatus,
} from '../../types/monetization';

interface MonetizationState {
  plans: SubscriptionPlan[];
  subscription: SubscriptionStatus | null;
  payments: PaymentRecord[];
  referral: ReferralStatus | null;
  analyticsUsage: AnalyticsUsage | null;
  analyticsOverview: AnalyticsOverview | null;
  loading: boolean;
  subscribing: boolean;
  error: string | null;
}

const initialState: MonetizationState = {
  plans: [],
  subscription: null,
  payments: [],
  referral: null,
  analyticsUsage: null,
  analyticsOverview: null,
  loading: false,
  subscribing: false,
  error: null,
};

export const fetchPlans = createAsyncThunk('monetization/plans', async (_, { rejectWithValue }) => {
  try {
    const res = await plansApi.list();
    return res.plans;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchSubscription = createAsyncThunk('monetization/subscription', async (_, { rejectWithValue }) => {
  try {
    return await subscriptionApi.current();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const subscribe = createAsyncThunk(
  'monetization/subscribe',
  async ({ planCode, period }: { planCode: string; period: 'monthly' | 'yearly' }, { dispatch, rejectWithValue }) => {
    try {
      const status = await subscriptionApi.subscribe(planCode, period);
      dispatch(setSubscription(status));
      return status;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const cancelSubscription = createAsyncThunk('monetization/cancel', async (_, { dispatch, rejectWithValue }) => {
  try {
    await subscriptionApi.cancel();
    dispatch(fetchSubscription());
    return true;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchPayments = createAsyncThunk('monetization/payments', async (_, { rejectWithValue }) => {
  try {
    const res = await paymentApi.history();
    return res.payments;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchReferral = createAsyncThunk('monetization/referral', async (_, { rejectWithValue }) => {
  try {
    return await referralApi.status();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchAnalyticsUsage = createAsyncThunk('monetization/analyticsUsage', async (days = 14, { rejectWithValue }) => {
  try {
    return await analyticsApi.usage(days);
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchAnalyticsOverview = createAsyncThunk('monetization/analyticsOverview', async (_, { rejectWithValue }) => {
  try {
    return await analyticsApi.overview();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

const monetizationSlice = createSlice({
  name: 'monetization',
  initialState,
  reducers: {
    setSubscription(state, action: PayloadAction<SubscriptionStatus>) {
      state.subscription = action.payload;
    },
    setReferral(state, action: PayloadAction<ReferralStatus>) {
      state.referral = action.payload;
    },
    clearError(state) {
      state.error = null;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchPlans.fulfilled, (state, action) => {
        state.plans = action.payload;
      })
      .addCase(fetchSubscription.fulfilled, (state, action) => {
        state.subscription = action.payload;
      })
      .addCase(fetchSubscription.rejected, (state, action) => {
        state.error = action.payload as string;
      })
      .addCase(subscribe.pending, (state) => {
        state.subscribing = true;
        state.error = null;
      })
      .addCase(subscribe.fulfilled, (state) => {
        state.subscribing = false;
      })
      .addCase(subscribe.rejected, (state, action) => {
        state.subscribing = false;
        state.error = action.payload as string;
      })
      .addCase(fetchPayments.fulfilled, (state, action) => {
        state.payments = action.payload;
      })
      .addCase(fetchReferral.fulfilled, (state, action) => {
        state.referral = action.payload;
      })
      .addCase(fetchAnalyticsUsage.fulfilled, (state, action) => {
        state.analyticsUsage = action.payload;
      })
      .addCase(fetchAnalyticsOverview.fulfilled, (state, action) => {
        state.analyticsOverview = action.payload;
      });
  },
});

export const { setSubscription, setReferral, clearError } = monetizationSlice.actions;

export default monetizationSlice.reducer;
