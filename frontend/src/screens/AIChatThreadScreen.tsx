import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AIMessageBubble from '../components/AIMessageBubble';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchConversation, sendMessage, clearError } from '../store/slices/aiSlice';
import { colors, radius, spacing, typography } from '../theme';
import { AI_ASSISTANTS } from '../types/ai';

type Props = NativeStackScreenProps<RootStackParamList, 'AIChatThread'>;

const SUGGESTIONS: Record<string, string[]> = {
  general: ['Plan something special for us', 'Summarize our week', 'Give us a fun challenge'],
  coach: ['How can we handle disagreements better?', 'Tips to feel more connected', 'What should we talk about tonight?'],
  memory: ['Write a caption for our favorite memory', 'Draft an anniversary message', 'What have we been up to lately?'],
  planner: ['Suggest a date idea this weekend', 'Build a weekly routine for us', 'Help me plan a surprise'],
  finance: ['How can we save more this month?', 'Review our budget together', 'Fun savings challenge ideas'],
  conversation: ['Draft a sweet good-morning message', 'A playful conversation starter', 'Write an apology draft'],
};

export default function AIChatThreadScreen({ route, navigation }: Props) {
  const dispatch = useAppDispatch();
  const { conversationId, assistant = 'general' } = route.params ?? {};
  const { messagesByConversation, sending, error } = useAppSelector((s) => s.ai);

  const [draft, setDraft] = useState('');
  const listRef = useRef<FlatList>(null);

  const messages = conversationId ? (messagesByConversation[conversationId] ?? []) : [];
  const currentAssistant = AI_ASSISTANTS.find((a) => a.key === assistant) ?? AI_ASSISTANTS[0];
  const lastModel = [...messages].reverse().find((m) => m.model_used)?.model_used ?? null;

  useEffect(() => {
    if (conversationId) {
      dispatch(fetchConversation(conversationId));
    } else {
      navigation.setOptions({ title: currentAssistant.title });
    }
  }, [conversationId, dispatch]);

  useEffect(() => {
    if (error) {
      const timer = setTimeout(() => dispatch(clearError()), 4000);
      return () => clearTimeout(timer);
    }
  }, [error, dispatch]);

  const handleSend = async (text?: string) => {
    const content = (text ?? draft).trim();
    if (!content || sending) {
      return;
    }
    setDraft('');
    await dispatch(sendMessage({ message: content, assistant, conversation_id: conversationId }));
  };

  return (
    <View style={styles.screen}>
      <KeyboardAvoidingView
        style={styles.flex}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        keyboardVerticalOffset={90}
      >
        <View style={styles.header}>
          <Text style={styles.headerTitle}>{currentAssistant.icon} {currentAssistant.title}</Text>
          {lastModel ? <Text style={styles.headerModel}>via {lastModel}</Text> : <Text style={styles.headerModel}>deepseek</Text>}
        </View>

        <FlatList
          ref={listRef}
          data={messages}
          keyExtractor={(item) => String(item.id)}
          contentContainerStyle={styles.listContent}
          ListEmptyComponent={
            <View style={styles.emptyWrap}>
              <Text style={styles.emptyTitle}>Ask {currentAssistant.title}</Text>
              <Text style={styles.emptyDesc}>{currentAssistant.tagline}</Text>
            </View>
          }
          renderItem={({ item }) => (
            <AIMessageBubble
              role={item.role === 'assistant' ? 'assistant' : 'user'}
              content={item.content}
              modelUsed={item.model_used}
              assistantIcon={currentAssistant.icon}
            />
          )}
          onContentSizeChange={() => listRef.current?.scrollToEnd({ animated: true })}
        />

        {/* Suggestion chips for new chats */}
        {messages.length === 0 && !sending ? (
          <View style={styles.suggestions}>
            {(SUGGESTIONS[assistant] ?? SUGGESTIONS.general).map((s) => (
              <Pressable key={s} style={styles.chip} onPress={() => handleSend(s)}>
                <Text style={styles.chipText}>{s}</Text>
              </Pressable>
            ))}
          </View>
        ) : null}

        {error ? (
          <View style={styles.errorBanner}>
            <Text style={styles.errorText}>{error}</Text>
          </View>
        ) : null}

        <View style={styles.inputRow}>
          <TextInput
            style={styles.input}
            value={draft}
            onChangeText={setDraft}
            placeholder="Message the AI…"
            placeholderTextColor={colors.textSecondary}
            selectionColor={colors.accent}
            multiline
            onSubmitEditing={() => handleSend()}
          />
          <Pressable style={[styles.send, (!draft.trim() || sending) && styles.sendDisabled]} onPress={() => handleSend()}>
            {sending ? <ActivityIndicator color="#06251D" /> : <Text style={styles.sendText}>➤</Text>}
          </Pressable>
        </View>
      </KeyboardAvoidingView>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: {
    flex: 1,
    backgroundColor: colors.background,
  },
  flex: {
    flex: 1,
  },
  header: {
    paddingHorizontal: 24,
    paddingTop: 12,
    paddingBottom: 8,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
    flexDirection: 'row',
    alignItems: 'baseline',
  },
  headerTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  headerModel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginLeft: spacing.sm,
    fontStyle: 'italic',
  },
  listContent: {
    padding: 24,
    paddingBottom: 16,
    flexGrow: 1,
  },
  emptyWrap: {
    alignItems: 'center',
    marginTop: 48,
  },
  emptyTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  emptyDesc: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.xs,
  },
  suggestions: {
    paddingHorizontal: 24,
    paddingBottom: spacing.sm,
  },
  chip: {
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    marginBottom: spacing.xs,
    alignSelf: 'flex-start',
  },
  chipText: {
    color: colors.accent,
    fontSize: typography.caption,
  },
  errorBanner: {
    backgroundColor: 'rgba(248,113,113,0.12)',
    marginHorizontal: 24,
    marginBottom: spacing.sm,
    borderRadius: radius.sm,
    padding: spacing.sm,
  },
  errorText: {
    color: colors.danger,
    fontSize: typography.caption,
  },
  inputRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    paddingHorizontal: 24,
    paddingBottom: 16,
  },
  input: {
    flex: 1,
    minHeight: 48,
    maxHeight: 120,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.md,
    color: colors.textPrimary,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    fontSize: typography.body,
    marginRight: spacing.sm,
  },
  send: {
    width: 48,
    height: 48,
    borderRadius: radius.md,
    backgroundColor: colors.accent,
    alignItems: 'center',
    justifyContent: 'center',
  },
  sendDisabled: {
    opacity: 0.5,
  },
  sendText: {
    color: '#06251D',
    fontSize: 20,
    fontWeight: '700',
  },
});
