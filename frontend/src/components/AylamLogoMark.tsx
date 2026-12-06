import React from 'react';
import { StyleSheet, View, ViewStyle } from 'react-native';

interface EmberlynLogoMarkProps {
  /** Container width/height in px. The circles are 2/3 of this, like the brand sheet. */
  size?: number;
  /** Soft emerald/teal glow behind the mark (default true). */
  glow?: boolean;
  style?: ViewStyle;
}

/**
 * The official Emberlyn brand mark — two circles, gently overlapping.
 * Each is a person; the brighter lens where they meet is "the moment
 * between us". Emerald #10B981 meets Teal Glow #2DD4BF with a screen
 * blend so the overlap glows brighter, wrapped in an emerald glow.
 */
export default function EmberlynLogoMark({ size = 96, glow = true, style }: EmberlynLogoMarkProps) {
  const circle = Math.round(size * (2 / 3));
  const top = Math.round((size - circle) / 2);

  return (
    <View style={[styles.container, { width: size, height: size }, style]}>
      <View
        style={[
          styles.circle,
          glow && styles.glowEmerald,
          {
            left: 0,
            top,
            width: circle,
            height: circle,
            borderRadius: circle / 2,
            backgroundColor: '#10B981',
          },
        ]}
      />
      <View
        style={[
          styles.circle,
          glow && styles.glowTeal,
          {
            right: 0,
            top,
            width: circle,
            height: circle,
            borderRadius: circle / 2,
            backgroundColor: '#2DD4BF',
          },
        ]}
      />
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    position: 'relative',
  },
  circle: {
    position: 'absolute',
    // Screen blend brightens the overlap, echoing the brand's glow lens.
    mixBlendMode: 'screen',
  },
  glowEmerald: {
    shadowColor: '#10B981',
    shadowOpacity: 0.55,
    shadowRadius: 22,
    shadowOffset: { width: 0, height: 0 },
    elevation: 6,
  },
  glowTeal: {
    shadowColor: '#2DD4BF',
    shadowOpacity: 0.4,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 0 },
    elevation: 5,
  },
});
