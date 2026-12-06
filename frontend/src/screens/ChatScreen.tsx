import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  Pressable,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { chatApi, mediaUrlFor } from '../api/chat';
import ChatBubble from '../components/ChatBubble';
import MessageInput from '../components/MessageInput';
import VoiceRecorder from '../components/VoiceRecorder';
import { useChatPolling } from '../hooks/useChatPolling';
import { RootStackParamList } from '../navigation/types';
import MessageCache from '../services/MessageCache';
import { messageTypeForKind, pickImage, uploadPickedMedia } from '../services/UploadService';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import {
  addLocalMessage,
  buildTempMessage,
  initChat,
  loadOlder,
  markRead,
  removeLocalMessage,
  sendMessage,
  sendTyping,
  setPartnerTyping,
} from '../store/slices/chatSlice';
import { colors, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Chat'>;

const POLL_INTERVAL_MS = 3000;
const TYPING_THROTTLE_MS = 2000;

export default function ChatScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { user, partner } = useAppSelector((s) => s.auth);
  const chat = useAppSelector((s) => s.chat);

  const myId = user?.id ?? null;
  const partnerId = partner?.id ?? null;

  const [draft, setDraft] = useState('');
  const [showRecorder, setShowRecorder] = useState(false);
  const lastTypingSentAt = useRef(0);

  // Real-time updates via lightweight polling.
  useChatPolling(POLL_INTERVAL_MS);

  useEffect(() => {
    if (partnerId) {
      dispatch(initChat(partnerId));
    }
  }, [partnerId, dispatch]);

  // Persist the last 200 messages locally (debounced) for offline viewing.
  useEffect(() => {
    if (!chat.initialized) {
      return;
    }
    const timer = setTimeout(() => {
      MessageCache.save(chat.messages).catch(() => undefined);
    }, 1200);
    return () => clearTimeout(timer);
  }, [chat.messages, chat.initialized]);

  // Expire the typing indicator after silence.
  useEffect(() => {
    if (!chat.partnerTyping) {
      return;
    }
    const timer = setTimeout(() => dispatch(setPartnerTyping(false)), 4000);
    return () => clearTimeout(timer);
  }, [chat.partnerTyping, dispatch]);

  // Auto-mark the partner's messages as read once they are on screen.
  useEffect(() => {
    if (!partnerId || !myId) {
      return;
    }
    const unread = chat.messages.filter(
      (m) => m.sender_id === partnerId && m.receiver_id === myId && m.status !== 'read',
    );
    if (unread.length > 0) {
      dispatch(markRead(unread[unread.length - 1].id));
    }
  }, [chat.messages, partnerId, myId, dispatch]);

  const handleSend = async () => {
    const content = draft.trim();
    if (!content || !myId || !partnerId || chat.sending) {
      return;
    }
    const clientId = `c_${Date.now()}_${Math.random().toString(36).slice(2, 10)}`;
    dispatch(
      addLocalMessage(buildTempMessage({ myId, partnerId, type: 'text', content, client_id: clientId })),
    );
    setDraft('');
    const result = await dispatch(
      sendMessage({ receiver_id: partnerId, type: 'text', content, client_id: clientId }),
    );
    if (sendMessage.rejected.match(result)) {
      dispatch(removeLocalMessage(clientId));
    }
  };

  const handleDraftChange = (value: string) => {
    setDraft(value);
    const now = Date.now();
    if (value.trim()) {
      if (now - lastTypingSentAt.current > TYPING_THROTTLE_MS) {
        lastTypingSentAt.current = now;
        dispatch(sendTyping(true));
      }
    } else {
      dispatch(sendTyping(false));
    }
  };

  const handleAttach = async () => {
    if (!myId || !partnerId) {
      return;
    }
    const picked = await pickImage();
    if (!picked) {
      return;
    }
    try {
      const media = await uploadPickedMedia(picked);
      const type = messageTypeForKind(media.media_type);
      const clientId = `c_${Date.now()}_${Math.random().toString(36).slice(2, 10)}`;
      dispatch(
        addLocalMessage(
          buildTempMessage({
            myId,
            partnerId,
            type,
            content: '',
            client_id: clientId,
            media_url: media.media_url,
            media_meta: media.media_meta,
            local_uri: picked.uri,
          }),
        ),
      );
      const result = await dispatch(
        sendMessage({
          receiver_id: partnerId,
          type,
          content: '',
          client_id: clientId,
          media_url: media.media_url,
          media_meta: media.media_meta,
        }),
      );
      if (sendMessage.rejected.match(result)) {
        dispatch(removeLocalMessage(clientId));
      }
    } catch {
      // Upload failed — nothing was added optimistically.
    }
  };

  const handleVoiceFinished = async (uri: string, durationMs: number) => {
    if (!myId || !partnerId) {
      return;
    }
    setShowRecorder(false);
    try {
      const media = await chatApi.upload(
        { uri, name: `voice-${Date.now()}.m4a`, type: 'audio/mp4' },
        'audio',
      );
      const mediaMeta = { ...media.media_meta, duration: Math.round(durationMs) };
      const clientId = `c_${Date.now()}_${Math.random().toString(36).slice(2, 10)}`;
      dispatch(
        addLocalMessage(
          buildTempMessage({
            myId,
            partnerId,
            type: 'voice',
            content: '',
            client_id: clientId,
            media_url: media.media_url,
            media_meta: mediaMeta,
            local_uri: uri,
          }),
        ),
      );
      await dispatch(
        sendMessage({
          receiver_id: partnerId,
          type: 'voice',
          content: '',
          client_id: clientId,
          media_url: media.media_url,
          media_meta: mediaMeta,
        }),
      );
    } catch {
      // Voice upload failed — user can retry by recording again.
    }
  };

  const data = [...chat.messages].reverse();

  return (
    <View style={styles.screen}>
      {/* Header */}
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <View style={styles.headerInfo}>
          <Text style={styles.headerName}>{partner?.name ?? 'Partner'}</Text>
          <Text style={[styles.headerStatus, chat.partnerTyping && styles.headerTyping]}>
            {chat.partnerTyping ? 'typing…' : 'online'}
          </Text>
        </View>
      </View>

      {/* Messages */}
      <FlatList
        style={styles.list}
        data={data}
        inverted
        keyExtractor={(item) => (item.id < 0 ? `temp-${item.client_id}` : String(item.id))}
        renderItem={({ item }) => (
          <ChatBubble
            message={item}
            isMine={item.sender_id === myId}
            onPressMedia={(message) => {
              const target = message.local_uri ?? mediaUrlFor(message);
              if (target) {
                navigation.navigate('MediaViewer', { uri: target, content: message.content });
              }
            }}
          />
        )}
        onEndReached={() => {
          if (chat.hasMore && !chat.loadingOlder && chat.messages.length > 0) {
            dispatch(loadOlder());
          }
        }}
        onEndReachedThreshold={0.4}
        ListHeaderComponent={
          chat.partnerTyping ? (
            <View style={styles.typingRow}>
              <View style={styles.typingBubble}>
                <Text style={styles.typingText}>…</Text>
              </View>
            </View>
          ) : null
        }
        ListFooterComponent={
          chat.loadingOlder ? <ActivityIndicator color={colors.accent} style={styles.loadingOlder} /> : null
        }
        contentContainerStyle={styles.listContent}
      />

      {/* Composer */}
      {showRecorder ? (
        <VoiceRecorder onFinished={handleVoiceFinished} onCancel={() => setShowRecorder(false)} />
      ) : (
        <MessageInput
          value={draft}
          onChangeText={handleDraftChange}
          onSend={handleSend}
          onAttach={handleAttach}
          onToggleRecorder={() => setShowRecorder(true)}
          sending={chat.sending}
        />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: {
    flex: 1,
    backgroundColor: colors.background,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
  },
  back: {
    width: 40,
    height: 40,
    alignItems: 'center',
    justifyContent: 'center',
  },
  backText: {
    color: colors.accent,
    fontSize: 34,
    fontWeight: '300',
    marginTop: -4,
  },
  headerInfo: {
    flex: 1,
    marginLeft: spacing.xs,
  },
  headerName: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  headerStatus: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  headerTyping: {
    color: colors.accent,
    fontStyle: 'italic',
  },
  list: {
    flex: 1,
  },
  listContent: {
    paddingVertical: spacing.md,
  },
  typingRow: {
    flexDirection: 'row',
    paddingHorizontal: spacing.md,
    marginVertical: 4,
  },
  typingBubble: {
    backgroundColor: colors.surface,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: colors.border,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  typingText: {
    color: colors.textSecondary,
    fontSize: 18,
    fontWeight: '700',
  },
  loadingOlder: {
    marginVertical: spacing.md,
  },
});
