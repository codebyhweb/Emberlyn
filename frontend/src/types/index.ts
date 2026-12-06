export interface User {
  id: number;
  uuid: string;
  name: string;
  email: string;
  status: 'active' | 'banned';
  invite_code: string;
  created_at: string;
}

export interface Pair {
  id: number;
  uuid: string;
  user_a_id: number;
  user_b_id: number;
  status: 'pending' | 'accepted' | 'rejected' | 'ended';
  paired_at: string | null;
  created_at: string;
  updated_at: string;
}

/** A couple space. A user can belong to multiple spaces (max 2 members each). */
export interface Space {
  id: number;
  uuid: string;
  name: string;
  code: string;
  pair_id: number | null;
  created_by: number;
  created_at: string;
  anniversary_date: string | null;
  partner_id: number | null;
  partner_name: string | null;
  partner_email: string | null;
}

export interface AuthResponse {
  token: string;
  token_type: string;
  expires_in: number;
  user: User;
  spaces: Space[];
}

export interface MeResponse {
  user: User;
  spaces: Space[];
}

/** Creator — creates a space while logged in. */
export interface CreateSpaceResponse {
  space: Space;
  space_code: string;
  spaces: Space[];
}

/** Joiner — joins a space with the code while logged in. */
export interface JoinSpaceResponse {
  space: Space;
  spaces: Space[];
}
