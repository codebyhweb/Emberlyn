import React from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { colors, radius, spacing } from '../theme';

interface MessageInputProps {
  value: string;
  onChangeText: (text: string) => void;
  onSend: () => void;
  onAttach: () => void;
  onToggleRecorder: () => void;
  sending: boolean;
  disabled?: boolean;
}

export default function MessageInput({
  value,
  onChangeText,
  onSend,
  onAttach,
  onToggleRecorder,
  sending,
  disabled = false,
}: MessageInputProps) {
  const canSend = value.trim().length > 0 && !sending && !disabled;

  return (
    <View style={styles.wrap}>
      <Pressable onPress={onAttach} style={styles.iconButton} hitSlop={8}>
        <Text style={styles.icon}>📎</Text>
      </Pressable>
      <TextInput
        style={styles.input}
        value={value}
        onChangeText={onChangeText}
        placeholder="Message…"
        placeholderTextColor={colors.textSecondary}
        multiline
        maxLength={5000}
      />
      <Pressable onPress={onToggleRecorder} style={styles.iconButton} hitSlop={8}>
        <Text style={styles.icon}>🎙️</Text>
      </Pressable>
      <Pressable
        onPress={onSend}
        disabled={!canSend}
        style={[styles.sendButton, !canSend && styles.sendDisabled]}
      >
        <Text style={styles.sendText}>➤</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    backgroundColor: colors.background,
    borderTopWidth: 1,
    borderTopColor: colors.border,
    gap: spacing.sm,
  },
  iconButton: {
    width: 40,
    height: 40,
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.surface,
  },
  icon: {
    fontSize: 18,
  },
  input: {
    flex: 1,
    minHeight: 40,
    maxHeight: 120,
    borderRadius: radius.pill,
    backgroundColor: colors.surface,
    color: colors.textPrimary,
    paddingHorizontal: spacing.md,
    paddingTop: 10,
    paddingBottom: 10,
    fontSize: 16,
  },
  sendButton: {
    width: 40,
    height: 40,
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.accent,
  },
  sendDisabled: {
    opacity: 0.4,
  },
  sendText: {
    color: colors.white,
    fontSize: 16,
  },
});
