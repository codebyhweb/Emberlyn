import React from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { MomentComment } from '../types/moments';
import { colors, radius, spacing, typography } from '../theme';
import { formatListTime } from '../utils/date';

interface CommentItemProps {
  comment: MomentComment;
  isMine: boolean;
  onDelete: (comment: MomentComment) => void;
}

export default function CommentItem({ comment, isMine, onDelete }: CommentItemProps) {
  return (
    <View style={styles.row}>
      <View style={styles.avatar}>
        <Text style={styles.avatarText}>{(comment.user_name ?? '?').charAt(0).toUpperCase()}</Text>
      </View>
      <View style={styles.body}>
        <View style={styles.top}>
          <Text style={styles.name}>{comment.user_name ?? 'Partner'}</Text>
          <Text style={styles.time}>{formatListTime(comment.created_at)}</Text>
        </View>
        <Text style={styles.text}>{comment.comment}</Text>
      </View>
      {isMine ? (
        <Pressable onPress={() => onDelete(comment)} hitSlop={8} style={styles.delete}>
          <Text style={styles.deleteText}>✕</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    paddingVertical: spacing.sm,
    gap: spacing.sm,
  },
  avatar: {
    width: 34,
    height: 34,
    borderRadius: radius.pill,
    backgroundColor: colors.accentSoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarText: {
    color: colors.accent,
    fontSize: 15,
    fontWeight: '800',
  },
  body: {
    flex: 1,
  },
  top: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  name: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  time: {
    color: colors.textSecondary,
    fontSize: 11,
  },
  text: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: 2,
    lineHeight: 20,
  },
  delete: {
    padding: 4,
  },
  deleteText: {
    color: colors.textSecondary,
    fontSize: 12,
  },
});
