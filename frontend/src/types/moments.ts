export type MomentMediaType = 'image' | 'video' | 'voice';

export interface MomentMedia {
  id: number;
  moment_id: number;
  media_type: MomentMediaType;
  media_url: string;
  thumbnail_url: string | null;
  file_size: number | null;
  duration_ms: number | null;
  width: number | null;
  height: number | null;
  sort_order: number;
  created_at: string;
}

export interface MomentCollectionLink {
  id: number;
  title: string;
}

export interface MomentReactionSummary {
  user_id: number;
  reaction_type: string;
  user_name?: string;
}

export interface Moment {
  id: number;
  uuid: string;
  pair_id: number;
  created_by: number;
  title: string;
  caption: string | null;
  memory_date: string;
  location_name: string | null;
  latitude: number | null;
  longitude: number | null;
  privacy_level: 'couple' | 'public';
  is_milestone: boolean;
  created_at: string;
  updated_at: string;
  media: MomentMedia[];
  reaction_count: number;
  my_reaction: string | null;
  comment_count: number;
  collections: MomentCollectionLink[];
  reactions?: MomentReactionSummary[];
}

export interface MomentComment {
  id: number;
  uuid: string | null;
  moment_id: number;
  user_id: number;
  comment: string;
  user_name: string | null;
  user_email: string | null;
  created_at: string;
}

export interface MomentCollection {
  id: number;
  uuid: string;
  pair_id: number;
  title: string;
  description: string | null;
  cover_image: string | null;
  created_by: number;
  moment_count: number;
  created_at: string;
  updated_at: string;
}

export interface MomentsCursor {
  before_date: string;
  before_id: number;
}

export interface MomentsListResponse {
  moments: Moment[];
  has_more: boolean;
  next_cursor: MomentsCursor | null;
}

export interface HighlightsResponse {
  recent: Moment[];
  top_liked: Moment[];
  top_commented: Moment[];
}

export interface MomentDetailsResponse {
  moment: Moment;
  comments: MomentComment[];
}

export interface MomentPayload {
  title?: string;
  caption?: string | null;
  memory_date?: string;
  location_name?: string | null;
  latitude?: number | null;
  longitude?: number | null;
  privacy_level?: 'couple' | 'public';
  is_milestone?: boolean;
}
