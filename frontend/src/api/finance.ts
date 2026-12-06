import { apiClient } from './client';
import {
  Bill,
  Budget,
  Expense,
  FinanceAnalytics,
  FinanceReportData,
  FinanceTrends,
  SavingsGoal,
} from '../types/finance';

export const expensesApi = {
  async list(params: Record<string, unknown> = {}): Promise<{ expenses: Expense[] }> {
    const { data } = await apiClient.get<{ data: { expenses: Expense[] } }>('/finance/expenses/list', { params });
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ expense: Expense }> {
    const { data } = await apiClient.post<{ data: { expense: Expense } }>('/finance/expenses/create', payload);
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ expense: Expense }> {
    const { data } = await apiClient.put<{ data: { expense: Expense } }>(`/finance/expenses/update/${id}`, payload);
    return data.data;
  },
  async remove(id: number): Promise<void> {
    await apiClient.delete(`/finance/expenses/delete/${id}`);
  },
  async receipt(file: { uri: string; name: string; type: string }): Promise<{ receipt_url: string }> {
    const form = new FormData();
    form.append('file', { uri: file.uri, name: file.name, type: file.type } as unknown as Blob);
    const { data } = await apiClient.post<{ data: { receipt_url: string } }>('/finance/expenses/receipt', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return data.data;
  },
};

export const budgetsApi = {
  async list(status = 'active'): Promise<{ budgets: Budget[] }> {
    const { data } = await apiClient.get<{ data: { budgets: Budget[] } }>('/finance/budgets/list', { params: { status } });
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ budget: Budget }> {
    const { data } = await apiClient.post<{ data: { budget: Budget } }>('/finance/budgets/create', payload);
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ budget: Budget }> {
    const { data } = await apiClient.put<{ data: { budget: Budget } }>(`/finance/budgets/update/${id}`, payload);
    return data.data;
  },
};

export const savingsApi = {
  async list(status = 'all'): Promise<{ goals: SavingsGoal[] }> {
    const { data } = await apiClient.get<{ data: { goals: SavingsGoal[] } }>('/finance/savings/list', { params: { status } });
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ goal: SavingsGoal }> {
    const { data } = await apiClient.post<{ data: { goal: SavingsGoal } }>('/finance/savings/create', payload);
    return data.data;
  },
  async contribute(id: number, amount: number, note?: string): Promise<{ goal: SavingsGoal; newly_achieved: boolean }> {
    const { data } = await apiClient.post<{ data: { goal: SavingsGoal; newly_achieved: boolean } }>(
      '/finance/savings/contribute',
      { id, amount, note },
    );
    return data.data;
  },
};

export const billsApi = {
  async list(): Promise<{ bills: Bill[] }> {
    const { data } = await apiClient.get<{ data: { bills: Bill[] } }>('/finance/bills/list');
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ bill: Bill }> {
    const { data } = await apiClient.post<{ data: { bill: Bill } }>('/finance/bills/create', payload);
    return data.data;
  },
  async pay(id: number): Promise<{ bill: Bill }> {
    const { data } = await apiClient.post<{ data: { bill: Bill } }>('/finance/bills/pay', { id });
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ bill: Bill }> {
    const { data } = await apiClient.put<{ data: { bill: Bill } }>(`/finance/bills/update/${id}`, payload);
    return data.data;
  },
};

export const reportsApi = {
  async get(type: 'weekly' | 'monthly' | 'yearly'): Promise<{ report: FinanceReportData }> {
    const { data } = await apiClient.get<{ data: { report: FinanceReportData } }>(`/finance/reports/${type}`);
    return data.data;
  },
};

export const analyticsApi = {
  async analytics(): Promise<FinanceAnalytics> {
    const { data } = await apiClient.get<{ data: FinanceAnalytics }>('/finance/analytics');
    return data.data;
  },
  async categories(params: { from?: string; to?: string } = {}): Promise<{ categories: FinanceAnalytics['by_category']; total: number }> {
    const { data } = await apiClient.get<{ data: { categories: FinanceAnalytics['by_category']; total: number } }>(
      '/finance/categories',
      { params },
    );
    return data.data;
  },
  async trends(params: { period?: string; months?: number } = {}): Promise<FinanceTrends> {
    const { data } = await apiClient.get<{ data: FinanceTrends }>('/finance/trends', { params });
    return data.data;
  },
};
