import { createAsyncThunk, createSlice, PayloadAction } from '@reduxjs/toolkit';
import { analyticsApi, billsApi, budgetsApi, expensesApi, reportsApi, savingsApi } from '../../api/finance';
import { getErrorMessage } from '../../api/client';
import {
  Bill,
  Budget,
  Expense,
  FinanceAnalytics,
  FinanceReportData,
  FinanceTrends,
  SavingsGoal,
} from '../../types/finance';

interface FinanceState {
  analytics: FinanceAnalytics | null;
  expenses: Expense[];
  budgets: Budget[];
  savings: SavingsGoal[];
  bills: Bill[];
  report: FinanceReportData | null;
  trends: FinanceTrends | null;
  loading: boolean;
  error: string | null;
}

const initialState: FinanceState = {
  analytics: null,
  expenses: [],
  budgets: [],
  savings: [],
  bills: [],
  report: null,
  trends: null,
  loading: false,
  error: null,
};

export const fetchAnalytics = createAsyncThunk('finance/analytics', async (_, { rejectWithValue }) => {
  try {
    return await analyticsApi.analytics();
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchExpenses = createAsyncThunk('finance/expenses', async (params: Record<string, unknown> = {}, { rejectWithValue }) => {
  try {
    const res = await expensesApi.list(params);
    return res.expenses;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createExpense = createAsyncThunk('finance/createExpense', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await expensesApi.create(payload);
    dispatch(addExpense(res.expense));
    dispatch(fetchAnalytics());
    return res.expense;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const deleteExpense = createAsyncThunk('finance/deleteExpense', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    await expensesApi.remove(id);
    dispatch(removeExpense(id));
    dispatch(fetchAnalytics());
    return id;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchBudgets = createAsyncThunk('finance/budgets', async (status = 'active', { rejectWithValue }) => {
  try {
    const res = await budgetsApi.list(status);
    return res.budgets;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createBudget = createAsyncThunk('finance/createBudget', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await budgetsApi.create(payload);
    dispatch(addBudget(res.budget));
    dispatch(fetchAnalytics());
    return res.budget;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchSavings = createAsyncThunk('finance/savings', async (status = 'all', { rejectWithValue }) => {
  try {
    const res = await savingsApi.list(status);
    return res.goals;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createSavingsGoal = createAsyncThunk('finance/createSavings', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await savingsApi.create(payload);
    dispatch(upsertSavings(res.goal));
    return res.goal;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const contribute = createAsyncThunk(
  'finance/contribute',
  async ({ id, amount, note }: { id: number; amount: number; note?: string }, { dispatch, rejectWithValue }) => {
    try {
      const res = await savingsApi.contribute(id, amount, note);
      dispatch(upsertSavings(res.goal));
      dispatch(fetchAnalytics());
      return res;
    } catch (error) {
      return rejectWithValue(getErrorMessage(error));
    }
  },
);

export const fetchBills = createAsyncThunk('finance/bills', async (_, { rejectWithValue }) => {
  try {
    const res = await billsApi.list();
    return res.bills;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const createBill = createAsyncThunk('finance/createBill', async (payload: Record<string, unknown>, { dispatch, rejectWithValue }) => {
  try {
    const res = await billsApi.create(payload);
    dispatch(addBill(res.bill));
    return res.bill;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const payBill = createAsyncThunk('finance/payBill', async (id: number, { dispatch, rejectWithValue }) => {
  try {
    const res = await billsApi.pay(id);
    dispatch(upsertBill(res.bill));
    dispatch(fetchAnalytics());
    return res.bill;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchReport = createAsyncThunk('finance/report', async (type: 'weekly' | 'monthly' | 'yearly', { rejectWithValue }) => {
  try {
    const res = await reportsApi.get(type);
    return res.report;
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

export const fetchTrends = createAsyncThunk('finance/trends', async (params: { period?: string; months?: number } = {}, { rejectWithValue }) => {
  try {
    return await analyticsApi.trends(params);
  } catch (error) {
    return rejectWithValue(getErrorMessage(error));
  }
});

const financeSlice = createSlice({
  name: 'finance',
  initialState,
  reducers: {
    addExpense(state, action: PayloadAction<Expense>) {
      state.expenses = [action.payload, ...state.expenses.filter((e) => e.id !== action.payload.id)];
    },
    removeExpense(state, action: PayloadAction<number>) {
      state.expenses = state.expenses.filter((e) => e.id !== action.payload);
    },
    addBudget(state, action: PayloadAction<Budget>) {
      state.budgets = [action.payload, ...state.budgets.filter((b) => b.id !== action.payload.id)];
    },
    upsertSavings(state, action: PayloadAction<SavingsGoal>) {
      const incoming = action.payload;
      state.savings = state.savings.map((g) => (g.id === incoming.id ? incoming : g));
      if (!state.savings.some((g) => g.id === incoming.id)) {
        state.savings.push(incoming);
      }
    },
    addBill(state, action: PayloadAction<Bill>) {
      state.bills = [action.payload, ...state.bills.filter((b) => b.id !== action.payload.id)];
    },
    upsertBill(state, action: PayloadAction<Bill>) {
      const incoming = action.payload;
      state.bills = state.bills.map((b) => (b.id === incoming.id ? incoming : b));
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchAnalytics.pending, (state) => {
        state.loading = true;
      })
      .addCase(fetchAnalytics.fulfilled, (state, action) => {
        state.loading = false;
        state.analytics = action.payload;
      })
      .addCase(fetchAnalytics.rejected, (state, action) => {
        state.loading = false;
        state.error = typeof action.payload === 'string' ? action.payload : 'Could not load finance data.';
      })
      .addCase(fetchExpenses.fulfilled, (state, action) => {
        state.expenses = action.payload;
      })
      .addCase(fetchBudgets.fulfilled, (state, action) => {
        state.budgets = action.payload;
      })
      .addCase(fetchSavings.fulfilled, (state, action) => {
        state.savings = action.payload;
      })
      .addCase(fetchBills.fulfilled, (state, action) => {
        state.bills = action.payload;
      })
      .addCase(fetchReport.fulfilled, (state, action) => {
        state.report = action.payload;
      })
      .addCase(fetchTrends.fulfilled, (state, action) => {
        state.trends = action.payload;
      });
  },
});

export const { addExpense, removeExpense, addBudget, upsertSavings, addBill, upsertBill } = financeSlice.actions;
export default financeSlice.reducer;
