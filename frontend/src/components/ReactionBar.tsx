import React from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { colors, radius, spacing } from '../theme';

export const REACTIONS = ['❤️', '😂', '😮', '😢', '😍', '👍', '🎉', '💯'];

interface ReactionBarProps {
  selected: string | null;
  onSelect: (reaction: string) => void;
  compact?: boolean;
}

export default function ReactionBar({ selected, onSelect, compact = false }: ReactionBarProps) {
  const list = compact ? REACTIONS.slice(0, 5) : REACTIONS;
  return (
    <ScrollView
      horizontal
      showsHorizontalScrollIndicator={false}
      contentContainerStyle={styles.row}
    >
      {list.map((emoji) => {
        const active = selected === emoji;
        return (
          <Pressable
            key={emoji}
            onPress={() => onSelect(emoji)}
            style={[styles.button, active && styles.buttonActive]}
          >
            <Text style={[styles.emoji, active && styles.emojiActive]}>{emoji}</Text>
          </Pressable>
        );
      })}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  row: {
    gap: spacing.sm,
    paddingVertical: spacing.xs,
  },
  button: {
    width: 44,
    height: 44,
    borderRadius: radius.pill,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    alignItems: 'center',
    justifyContent: 'center',
  },
  buttonActive: {
    borderColor: colors.accent,
    backgroundColor: colors.accentSoft,
  },
  emoji: {
    fontSize: 20,
  },
  emojiActive: {
    transform: [{ scale: 1.2 }],
  },
});
