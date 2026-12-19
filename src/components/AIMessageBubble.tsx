import React from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { colors, radius, spacing, typography } from '../theme';

interface Props {
  role: 'user' | 'assistant';
  content: string;
  modelUsed?: string | null;
  assistantIcon?: string;
}

/**
 * Bubble for AI chat messages. Assistant bubbles show the model that
 * produced the reply (routing transparency).
 */
export default function AIMessageBubble({ role, content, modelUsed, assistantIcon = '🤖' }: Props) {
  const isUser = role === 'user';
  return (
    <View style={[styles.row, isUser ? styles.rowUser : styles.rowAssistant]}>
      {!isUser ? <Text style={styles.avatar}>{assistantIcon}</Text> : null}
      <View style={[styles.bubble, isUser ? styles.bubbleUser : styles.bubbleAssistant]}>
        <Text style={isUser ? styles.textUser : styles.textAssistant}>{content}</Text>
        {!isUser && modelUsed ? (
          <Text style={styles.model}>{modelUsed}</Text>
        ) : null}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    marginVertical: spacing.xs,
    alignItems: 'flex-end',
  },
  rowUser: {
    justifyContent: 'flex-end',
  },
  rowAssistant: {
    justifyContent: 'flex-start',
  },
  avatar: {
    fontSize: typography.body,
    marginRight: spacing.sm,
    marginBottom: spacing.xs,
  },
  bubble: {
    maxWidth: '82%',
    borderRadius: radius.lg,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm + 2,
  },
  bubbleUser: {
    backgroundColor: colors.accent,
    borderBottomRightRadius: radius.sm,
  },
  bubbleAssistant: {
    backgroundColor: colors.surfaceAlt,
    borderBottomLeftRadius: radius.sm,
  },
  textUser: {
    color: '#06251D',
    fontSize: typography.body,
    lineHeight: 22,
  },
  textAssistant: {
    color: colors.textPrimary,
    fontSize: typography.body,
    lineHeight: 22,
  },
  model: {
    color: colors.textSecondary,
    fontSize: 11,
    marginTop: spacing.xs,
    textAlign: 'right',
    fontStyle: 'italic',
  },
});
