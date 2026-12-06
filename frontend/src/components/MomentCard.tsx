import React from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Moment } from '../types/moments';
import { colors, radius, spacing, typography } from '../theme';
import { formatDay } from '../utils/date';
import MediaGrid from './MediaGrid';

interface MomentCardProps {
  moment: Moment;
  onPress: (moment: Moment) => void;
}

/**
 * Memory card for the timeline: media grid, title/caption, date + location,
 * and a reactions/comments summary row.
 */
export default function MomentCard({ moment, onPress }: MomentCardProps) {
  const hasMedia = moment.media.length > 0;

  return (
    <Pressable
      onPress={() => onPress(moment)}
      style={({ pressed }) => [styles.card, pressed && styles.pressed]}
    >
      {hasMedia ? <MediaGrid media={moment.media} /> : null}

      <View style={styles.body}>
        {moment.is_milestone ? (
          <View style={styles.milestoneBadge}>
            <Text style={styles.milestoneText}>⭐ Milestone</Text>
          </View>
        ) : null}

        {moment.title ? <Text style={styles.title}>{moment.title}</Text> : null}
        {moment.caption ? (
          <Text style={styles.caption} numberOfLines={2}>
            {moment.caption}
          </Text>
        ) : null}

        <View style={styles.metaRow}>
          <Text style={styles.meta}>
            {formatDay(moment.memory_date)}
            {moment.location_name ? ` · ${moment.location_name}` : ''}
          </Text>
        </View>

        <View style={styles.statsRow}>
          <View style={styles.stat}>
            <Text style={styles.statIcon}>{moment.my_reaction ?? '❤️'}</Text>
            <Text style={styles.statText}>{moment.reaction_count}</Text>
          </View>
          <View style={styles.stat}>
            <Text style={styles.statIcon}>💬</Text>
            <Text style={styles.statText}>{moment.comment_count}</Text>
          </View>
          {moment.collections.length > 0 ? (
            <Text style={styles.collectionHint} numberOfLines={1}>
              {moment.collections.map((c) => `#${c.title}`).join(' ')}
            </Text>
          ) : null}
        </View>
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    overflow: 'hidden',
    marginBottom: spacing.md,
  },
  pressed: {
    opacity: 0.9,
  },
  body: {
    padding: spacing.md,
  },
  milestoneBadge: {
    alignSelf: 'flex-start',
    backgroundColor: colors.accentSoft,
    borderRadius: radius.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: 2,
    marginBottom: spacing.xs,
  },
  milestoneText: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  title: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginBottom: 2,
  },
  caption: {
    color: colors.textSecondary,
    fontSize: typography.body,
    lineHeight: 21,
  },
  metaRow: {
    marginTop: spacing.xs,
  },
  meta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  statsRow: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.sm,
    gap: spacing.lg,
  },
  stat: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  statIcon: {
    fontSize: 14,
  },
  statText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  collectionHint: {
    flex: 1,
    color: colors.accent,
    fontSize: typography.caption,
    textAlign: 'right',
  },
});
