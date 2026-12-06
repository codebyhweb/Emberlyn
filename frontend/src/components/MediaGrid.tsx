import React from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { momentThumbnailUrl } from '../api/moments';
import { MomentMedia } from '../types/moments';
import { colors, radius } from '../theme';
import AuthImage from './AuthImage';

interface MediaGridProps {
  media: MomentMedia[];
  maxItems?: number;
}

function formatDuration(durationMs: number | null): string {
  if (!durationMs) {
    return '';
  }
  const seconds = Math.round(durationMs / 1000);
  const m = Math.floor(seconds / 60);
  const s = seconds % 60;
  return `${m}:${String(s).padStart(2, '0')}`;
}

/**
 * Thumbnail grid for a moment card. Shows up to 4 items in a 2x2 grid;
 * videos and voice notes get a type badge.
 */
export default function MediaGrid({ media, maxItems = 4 }: MediaGridProps) {
  if (media.length === 0) {
    return null;
  }
  const images = media.slice(0, maxItems);
  const isSingle = images.length === 1;

  return (
    <View style={[styles.grid, isSingle && styles.single]}>
      {images.map((item) => (
        <View key={item.id} style={[styles.cell, isSingle && styles.singleCell]}>
          {item.thumbnail_url ? (
            <AuthImage source={{ uri: momentThumbnailUrl(item) }} style={styles.image} resizeMode="cover" />
          ) : (
            <View style={[styles.image, styles.placeholder]}>
              <Text style={styles.placeholderIcon}>{item.media_type === 'video' ? '🎬' : '🎙️'}</Text>
            </View>
          )}
          {item.media_type !== 'image' ? (
            <View style={styles.badge}>
              <Text style={styles.badgeText}>
                {item.media_type === 'video' ? '▶ ' : '🎙 '}
                {item.media_type === 'video' ? formatDuration(item.duration_ms) : 'Voice'}
              </Text>
            </View>
          ) : null}
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 4,
  },
  single: {
    gap: 0,
  },
  cell: {
    width: '49%',
    aspectRatio: 1,
    borderRadius: radius.sm,
    overflow: 'hidden',
  },
  singleCell: {
    width: '100%',
    aspectRatio: 4 / 3,
  },
  image: {
    width: '100%',
    height: '100%',
  },
  placeholder: {
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    justifyContent: 'center',
  },
  placeholderIcon: {
    fontSize: 32,
  },
  badge: {
    position: 'absolute',
    bottom: 6,
    left: 6,
    backgroundColor: 'rgba(0,0,0,0.6)',
    borderRadius: radius.sm,
    paddingHorizontal: 6,
    paddingVertical: 2,
  },
  badgeText: {
    color: colors.white,
    fontSize: 11,
    fontWeight: '600',
  },
});
