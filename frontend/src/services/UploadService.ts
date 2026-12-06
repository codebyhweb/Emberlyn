import * as ImagePicker from 'expo-image-picker';
import { chatApi } from '../api/chat';
import { MediaMeta, MessageType } from '../types/chat';

export interface PickedMedia {
  uri: string;
  name: string;
  type: string;
  kind: 'image' | 'video' | 'audio' | 'file';
}

/**
 * Pick an image from the library, compressing it client-side (quality 0.7)
 * before it is uploaded.
 */
export async function pickImage(): Promise<PickedMedia | null> {
  const permission = await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (!permission.granted) {
    return null;
  }
  const result = await ImagePicker.launchImageLibraryAsync({
    mediaTypes: ['images'],
    quality: 0.7,
    allowsEditing: true,
  });
  if (result.canceled || result.assets.length === 0) {
    return null;
  }
  const asset = result.assets[0];
  return {
    uri: asset.uri,
    name: asset.fileName ?? `image-${Date.now()}.jpg`,
    type: asset.mimeType ?? 'image/jpeg',
    kind: 'image',
  };
}

/**
 * Pick multiple images (for a moment) with client-side compression.
 */
export async function pickImages(): Promise<PickedMedia[] | null> {
  const permission = await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (!permission.granted) {
    return null;
  }
  const result = await ImagePicker.launchImageLibraryAsync({
    mediaTypes: ['images'],
    quality: 0.7,
    allowsMultipleSelection: true,
    selectionLimit: 10,
  });
  if (result.canceled || result.assets.length === 0) {
    return null;
  }
  return result.assets.map((asset) => ({
    uri: asset.uri,
    name: asset.fileName ?? `image-${Date.now()}-${String(asset.uri.split('/').pop() ?? 'x')}.jpg`,
    type: asset.mimeType ?? 'image/jpeg',
    kind: 'image' as const,
  }));
}

export async function uploadPickedMedia(picked: PickedMedia): Promise<{
  media_url: string;
  media_type: string;
  media_meta: MediaMeta;
}> {
  return chatApi.upload({ uri: picked.uri, name: picked.name, type: picked.type }, picked.kind);
}

export function messageTypeForKind(kind: string): MessageType {
  if (kind === 'audio') {
    return 'voice';
  }
  if (kind === 'image' || kind === 'video') {
    return kind;
  }
  return 'file';
}
