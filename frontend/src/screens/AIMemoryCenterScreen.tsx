import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { deleteMemory, fetchMemories, saveMemory } from '../store/slices/aiSlice';
import { colors, radius, spacing, typography } from '../theme';
import { AI_MEMORY_TYPES, AIMemoryType } from '../types/ai';

type Props = NativeStackScreenProps<RootStackParamList, 'AIMemoryCenter'>;

export default function AIMemoryCenterScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { memories } = useAppSelector((s) => s.ai);

  const [selectedType, setSelectedType] = useState<AIMemoryType>('preference');
  const [content, setContent] = useState('');
  const [search, setSearch] = useState('');
  const [saving, setSaving] = useState(false);
  const [saved, setSaved] = useState(false);

  useEffect(() => {
    dispatch(fetchMemories({}));
  }, [dispatch]);

  const handleSearch = (text: string) => {
    setSearch(text);
    dispatch(fetchMemories({ q: text }));
  };

  const handleSave = async () => {
    if (!content.trim() || saving) {
      return;
    }
    setSaving(true);
    const result = await dispatch(saveMemory({ memory_type: selectedType, content: content.trim() }));
    setSaving(false);
    if (saveMemory.fulfilled.match(result)) {
      setContent('');
      setSaved(true);
      setTimeout(() => setSaved(false), 2500);
    }
  };

  return (
    <Screen scroll keyboard>
      <Text style={styles.title}>Memory Center</Text>
      <Text style={styles.subtitle}>
        The things AI remembers so it can feel truly personal — anniversaries, preferences, routines.
      </Text>

      {/* Save new memory */}
      <Text style={styles.sectionTitle}>Teach the AI</Text>
      <View style={styles.typeRow}>
        {AI_MEMORY_TYPES.map((type) => (
          <Pressable
            key={type.key}
            style={[styles.typeChip, selectedType === type.key && styles.typeChipActive]}
            onPress={() => setSelectedType(type.key)}
          >
            <Text style={styles.typeIcon}>{type.icon}</Text>
            <Text style={[styles.typeLabel, selectedType === type.key && styles.typeLabelActive]}>{type.label}</Text>
          </Pressable>
        ))}
      </View>
      <TextInput
        style={styles.input}
        value={content}
        onChangeText={setContent}
        placeholder="e.g. We love sunrise walks and trying new coffee spots."
        placeholderTextColor={colors.textSecondary}
        selectionColor={colors.accent}
        multiline
      />
      <AppButton
        title={saving ? 'Saving…' : 'Save memory'}
        onPress={handleSave}
        disabled={saving || !content.trim()}
      />
      {saved ? <Text style={styles.saved}>💚 Saved — the AI will remember this.</Text> : null}

      {/* Stored memories */}
      <Text style={styles.sectionTitle}>Stored memories</Text>
      <TextInput
        style={styles.search}
        value={search}
        onChangeText={handleSearch}
        placeholder="Search memories…"
        placeholderTextColor={colors.textSecondary}
        selectionColor={colors.accent}
      />
      {memories.length === 0 ? (
        <Text style={styles.empty}>No memories stored yet.</Text>
      ) : (
        memories.map((memory) => {
          const typeMeta = AI_MEMORY_TYPES.find((t) => t.key === memory.memory_type);
          return (
            <View key={memory.id} style={styles.memoryCard}>
              <Text style={styles.memoryIcon}>{typeMeta?.icon ?? '📝'}</Text>
              <View style={styles.memoryBody}>
                <Text style={styles.memoryText}>{memory.content}</Text>
                <Text style={styles.memoryMeta}>
                  {memory.memory_type} · {memory.created_at.slice(0, 10)}
                </Text>
              </View>
              <Pressable onPress={() => dispatch(deleteMemory(memory.id))} hitSlop={8}>
                <Text style={styles.delete}>✕</Text>
              </Pressable>
            </View>
          );
        })
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  title: {
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    marginTop: spacing.lg,
  },
  subtitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.xs,
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  typeRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    marginBottom: spacing.sm,
  },
  typeChip: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.xs,
    marginRight: spacing.sm,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  typeChipActive: {
    backgroundColor: colors.accentSoft,
    borderColor: colors.accent,
  },
  typeIcon: {
    fontSize: 14,
    marginRight: 4,
  },
  typeLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  typeLabelActive: {
    color: colors.accent,
    fontWeight: '700',
  },
  input: {
    minHeight: 88,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.md,
    color: colors.textPrimary,
    padding: spacing.md,
    fontSize: typography.body,
    textAlignVertical: 'top',
    marginBottom: spacing.md,
  },
  saved: {
    color: colors.success,
    fontSize: typography.caption,
    marginTop: spacing.sm,
  },
  search: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.md,
    color: colors.textPrimary,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    fontSize: typography.body,
    marginBottom: spacing.md,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  memoryCard: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  memoryIcon: {
    fontSize: 20,
    marginRight: spacing.md,
  },
  memoryBody: {
    flex: 1,
  },
  memoryText: {
    color: colors.textPrimary,
    fontSize: typography.body,
    lineHeight: 22,
  },
  memoryMeta: {
    color: colors.textSecondary,
    fontSize: 11,
    marginTop: spacing.xs,
    textTransform: 'capitalize',
  },
  delete: {
    color: colors.danger,
    fontSize: 16,
    marginLeft: spacing.sm,
  },
});
