import React, { useEffect, useState } from 'react';
import { FlatList, Pressable, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { deleteConversation, fetchConversations } from '../store/slices/aiSlice';
import { colors, radius, spacing, typography } from '../theme';
import { AI_ASSISTANTS } from '../types/ai';

type Props = NativeStackScreenProps<RootStackParamList, 'AIChat'>;

const assistantFor = (key: string) => AI_ASSISTANTS.find((a) => a.key === key);

export default function AIChatScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { conversations } = useAppSelector((s) => s.ai);

  useEffect(() => {
    dispatch(fetchConversations());
  }, [dispatch]);

  return (
    <Screen>
      <FlatList
        data={conversations}
        keyExtractor={(item) => String(item.id)}
        contentContainerStyle={styles.content}
        ListHeaderComponent={
          <>
            <Text style={styles.title}>AI Conversations</Text>
            <Text style={styles.subtitle}>Your chats with the Emberlyn AI.</Text>
            <Pressable
              style={styles.newChat}
              onPress={() => navigation.navigate('AIChatThread', { assistant: 'general' })}
            >
              <Text style={styles.newChatText}>＋ New conversation</Text>
            </Pressable>
          </>
        }
        ListEmptyComponent={<Text style={styles.empty}>No conversations yet. Start a new one!</Text>}
        renderItem={({ item }) => {
          const assistant = assistantFor(item.assistant);
          return (
            <Pressable
              style={({ pressed }) => [styles.row, pressed && styles.pressed]}
              onPress={() => navigation.navigate('AIChatThread', { conversationId: item.id })}
              onLongPress={() => dispatch(deleteConversation(item.id))}
            >
              <Text style={styles.rowIcon}>{assistant?.icon ?? '🤖'}</Text>
              <View style={styles.rowBody}>
                <Text style={styles.rowTitle} numberOfLines={1}>
                  {item.title}
                </Text>
                <Text style={styles.rowSnippet} numberOfLines={1}>
                  {item.last_reply ?? 'No replies yet'}
                </Text>
              </View>
              <View style={styles.rowMeta}>
                <Text style={styles.rowCount}>{item.user_messages}</Text>
                {item.model_used ? <Text style={styles.rowModel} numberOfLines={1}>{item.model_used}</Text> : null}
              </View>
            </Pressable>
          );
        }}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  content: {
    padding: 24,
    paddingBottom: 48,
  },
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
  newChat: {
    backgroundColor: colors.accent,
    borderRadius: radius.md,
    paddingVertical: spacing.md,
    alignItems: 'center',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  newChatText: {
    color: '#06251D',
    fontSize: typography.body,
    fontWeight: '700',
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.lg,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginVertical: spacing.xs,
    borderWidth: 1,
    borderColor: colors.border,
  },
  pressed: {
    backgroundColor: colors.surfaceAlt,
  },
  rowIcon: {
    fontSize: 24,
    marginRight: spacing.md,
  },
  rowBody: {
    flex: 1,
  },
  rowTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  rowSnippet: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  rowMeta: {
    alignItems: 'flex-end',
    marginLeft: spacing.sm,
  },
  rowCount: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  rowModel: {
    color: colors.textSecondary,
    fontSize: 10,
    maxWidth: 90,
    marginTop: 2,
  },
});
