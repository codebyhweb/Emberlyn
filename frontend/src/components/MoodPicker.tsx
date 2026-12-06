import React from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { MOOD_CATALOG, MOOD_TYPES } from '../types/wellness';
import { colors, radius, spacing, typography } from '../theme';

interface MoodPickerProps {
  selected: string | null;
  onSelect: (type: string) => void;
}

/**
 * Grid picker of the 12 supported moods.
 */
export default function MoodPicker({ selected, onSelect }: MoodPickerProps) {
  return (
    <View style={styles.grid}>
      {MOOD_TYPES.map((type) => {
        const meta = MOOD_CATALOG[type];
        const active = selected === type;
        return (
          <Pressable
            key={type}
            onPress={() => onSelect(type)}
            style={[styles.cell, active && { borderColor: meta.color, backgroundColor: `${meta.color}22` }]}
          >
            <Text style={styles.emoji}>{meta.emoji}</Text>
            <Text style={[styles.label, active && { color: meta.color }]}>{meta.label}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
  cell: {
    width: '31%',
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    paddingVertical: spacing.md,
    alignItems: 'center',
  },
  emoji: {
    fontSize: 28,
  },
  label: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 4,
    fontWeight: '600',
  },
});
