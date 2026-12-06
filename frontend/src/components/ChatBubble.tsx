import React, { useEffect, useState } from 'react';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { mediaUrlFor } from '../api/chat';
import TokenStorage from '../services/TokenStorage';
import { ChatMessage } from '../types/chat';
import { colors, radius, spacing, typography } from '../theme';
import { formatTime } from '../utils/date';
import VoicePlayer from './VoicePlayer';

interface ChatBubbleProps {
  message: ChatMessage;
  isMine: boolean;
  onPressMedia: (message: ChatMessage) => void;
}

export default function ChatBubble({ message, isMine, onPressMedia }: ChatBubbleProps) {
  const [token, setToken] = useState<string | null>(null);

  useEffect(() => {
    TokenStorage.getAccessToken().then(setToken);
  }, []);

  // Optimistic messages render their local file; persisted messages load
  // through the authenticated /chat/media/{id} endpoint.
  const uri = message.local_uri ?? mediaUrlFor(message);
  const headers = token ? { Authorization: `Bearer ${token}` } : undefined;
  const mediaMeta = message.media_meta;

  return (
    <View style={[styles.row, isMine ? styles.rowMine : styles.rowTheirs]}>
      <View style={[styles.bubble, isMine ? styles.bubbleMine : styles.bubbleTheirs]}>
        {message.type === 'text' && message.content ? (
          <Text style={[styles.text, isMine ? styles.textMine : styles.textTheirs]}>{message.content}</Text>
        ) : null}

        {message.type === 'image' && uri ? (
          <Pressable onPress={() => onPressMedia(message)}>
            <Image
              source={{ uri, headers }}
              style={[
                styles.image,
                mediaMeta?.width && mediaMeta?.height
                  ? { aspectRatio: mediaMeta.width / mediaMeta.height }
                  : null,
              ]}
              resizeMode="cover"
            />
          </Pressable>
        ) : null}

        {message.type === 'video' && uri ? (
          <Pressable onPress={() => onPressMedia(message)} style={styles.mediaCard}>
            <Text style={styles.mediaIcon}>🎬</Text>
            <Text style={styles.mediaLabel}>Video</Text>
          </Pressable>
        ) : null}

        {message.type === 'voice' && uri ? <VoicePlayer uri={uri} /> : null}

        {message.type === 'file' && uri ? (
          <Pressable onPress={() => onPressMedia(message)} style={styles.mediaCard}>
            <Text style={styles.mediaIcon}>📄</Text>
            <Text style={styles.mediaLabel}>{message.content || 'File'}</Text>
          </Pressable>
        ) : null}

        <View style={styles.metaRow}>
          <Text style={styles.time}>{formatTime(message.created_at)}</Text>
          {isMine ? <StatusTicks status={message.status} /> : null}
        </View>
      </View>
    </View>
  );
}

function StatusTicks({ status }: { status: ChatMessage['status'] }) {
  return (
    <Text style={[styles.ticks, status === 'read' && styles.ticksRead]}>
      {status === 'sent' ? '✓' : '✓✓'}
    </Text>
  );
}

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    marginVertical: 4,
    paddingHorizontal: spacing.md,
  },
  rowMine: {
    justifyContent: 'flex-end',
  },
  rowTheirs: {
    justifyContent: 'flex-start',
  },
  bubble: {
    maxWidth: '78%',
    borderRadius: radius.lg,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  bubbleMine: {
    backgroundColor: colors.accentSoft,
    borderBottomRightRadius: radius.sm,
  },
  bubbleTheirs: {
    backgroundColor: colors.surface,
    borderBottomLeftRadius: radius.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  text: {
    fontSize: typography.body,
    lineHeight: 22,
  },
  textMine: {
    color: colors.textPrimary,
  },
  textTheirs: {
    color: colors.textPrimary,
  },
  image: {
    width: 220,
    maxWidth: '100%',
    height: 160,
    borderRadius: radius.md,
    marginTop: 2,
  },
  mediaCard: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: spacing.sm,
    gap: spacing.sm,
  },
  mediaIcon: {
    fontSize: 24,
  },
  mediaLabel: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  metaRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'flex-end',
    marginTop: 4,
    gap: 4,
  },
  time: {
    color: colors.textSecondary,
    fontSize: 11,
  },
  ticks: {
    color: colors.textSecondary,
    fontSize: 11,
    fontWeight: '700',
  },
  ticksRead: {
    color: colors.accent,
  },
});
