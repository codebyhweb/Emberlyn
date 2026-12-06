import { apiClient } from './client';
import {
  AuthResponse,
  CreateSpaceResponse,
  JoinSpaceResponse,
  MeResponse,
} from '../types';

export interface LoginPayload {
  email: string;
  password: string;
}

export interface RegisterPayload {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
}

export interface CreateSpacePayload {
  space_name: string;
}

export const authApi = {
  async register(payload: RegisterPayload): Promise<AuthResponse> {
    const { data } = await apiClient.post<{ data: AuthResponse }>('/auth/register', payload);
    return data.data;
  },

  async login(payload: LoginPayload): Promise<AuthResponse> {
    const { data } = await apiClient.post<{ data: AuthResponse }>('/auth/login', payload);
    return data.data;
  },

  async createSpace(payload: CreateSpacePayload): Promise<CreateSpaceResponse> {
    const { data } = await apiClient.post<{ data: CreateSpaceResponse }>('/auth/create-space', payload);
    return data.data;
  },

  async joinSpace(inviteCode: string): Promise<JoinSpaceResponse> {
    const { data } = await apiClient.post<{ data: JoinSpaceResponse }>('/auth/join-space', {
      invite_code: inviteCode,
    });
    return data.data;
  },

  async me(): Promise<MeResponse> {
    const { data } = await apiClient.get<{ data: MeResponse }>('/auth/me');
    return data.data;
  },

  async logout(): Promise<void> {
    await apiClient.post('/auth/logout');
  },
};
