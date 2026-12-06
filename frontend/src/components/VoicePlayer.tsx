import React from 'react';
import { Pressable, StyleSheet, Text } from 'react-native';
import { useAudioPlayer, useAudioPlayerStatus } from 'expo-audio';
import { colors, radius } from '../theme';

interface VoicePlayerProps {
  uri: string;
}

/**
 * Play/pause control for voice messages.
 */
export default function VoicePlayer({ uri }: VoicePlayerProps) {
  const player = useAudioPlayer(uri);
  const status = useAudioPlayerStatus(player);

  const toggle = () => {
    if (status.playing) {
      player.pause();
    } else {
      if (status.didJustFinish) {
        player.seekTo(0);
      }
      player.play();
    }
  };

  const current = Math.max(0, Math.round(status.currentTime ?? 0));
  const total = Math.max(0, Math.round(status.duration ?? 0));

  return (
    <Pressable onPress={toggle} style={styles.player}>
      <Text style={styles.icon}>{status.playing ? '⏸' : '▶'}</Text>
      <Text style={styles.duration}>
        {current}s{total > 0 ? ` / ${total}s` : ''}
      </Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  player: {
    flexDirection: 'row',
    alignItems: 'center',
    minWidth: 140,
    gap: 10,
    paddingVertical: 6,
  },
  icon: {
    color: colors.accent,
    fontSize: 16,
  },
  duration: {
    color: colors.textPrimary,
    fontSize: 14,
    fontVariant: ['tabular-nums'],
  },
});
