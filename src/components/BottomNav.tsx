import React from 'react';
import { StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { MaterialCommunityIcons } from '@expo/vector-icons';

export type AppTab = 'Home' | 'Moments' | 'Feel' | 'Chat' | 'Space';

type IconName = keyof typeof MaterialCommunityIcons.glyphMap;

const TABS: { key: AppTab; label: string; icon: IconName }[] = [
  { key: 'Home', label: 'Home', icon: 'home-variant' },
  { key: 'Moments', label: 'Moments', icon: 'camera-outline' },
  { key: 'Feel', label: 'Feel', icon: 'heart-pulse' },
  { key: 'Chat', label: 'Chat', icon: 'message-processing-outline' },
  { key: 'Space', label: 'Space', icon: 'dots-grid' },
];

interface BottomNavProps {
  active: AppTab;
  onNavigate: (tab: AppTab) => void;
}

/**
 * The custom bottom menu from the Emberlyn design — rendered on each main
 * tab screen. The React Navigation tab bar is hidden.
 */
export default function BottomNav({ active, onNavigate }: BottomNavProps) {
  return (
    <View style={styles.bar}>
      {TABS.map((t) => {
        const isActive = t.key === active;
        return (
          <TouchableOpacity
            key={t.key}
            style={styles.item}
            activeOpacity={0.7}
            onPress={() => onNavigate(t.key)}
          >
            {isActive ? (
              <LinearGradient
                colors={['#34d399', '#059669']}
                style={[styles.icon, styles.iconActive]}
              >
                <MaterialCommunityIcons name={t.icon} size={16} color="#04120c" />
              </LinearGradient>
            ) : (
              <View style={[styles.icon, styles.iconInactive]}>
                <MaterialCommunityIcons name={t.icon} size={16} color="rgba(200,224,214,0.45)" />
              </View>
            )}
            <Text style={[styles.label, isActive ? styles.labelActive : styles.labelInactive]}>
              {t.label}
            </Text>
          </TouchableOpacity>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  bar: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-around',
    paddingTop: 10,
    paddingBottom: 22,
    backgroundColor: 'rgba(7, 16, 12, 0.85)',
    borderTopWidth: 1,
    borderTopColor: 'rgba(255, 255, 255, 0.06)',
  },
  item: {
    alignItems: 'center',
    paddingHorizontal: 10,
    paddingVertical: 4,
  },
  icon: {
    width: 24,
    height: 24,
    borderRadius: 8,
    marginBottom: 5,
    alignItems: 'center',
    justifyContent: 'center',
  },
  iconActive: {
    shadowColor: '#34d399',
    shadowOffset: { width: 0, height: 0 },
    shadowOpacity: 0.6,
    shadowRadius: 8,
    elevation: 4,
  },
  iconInactive: {
    backgroundColor: 'rgba(255, 255, 255, 0.09)',
  },
  label: {
    fontSize: 10.5,
    fontWeight: '600',
  },
  labelActive: {
    color: '#34d399',
  },
  labelInactive: {
    color: 'rgba(200, 224, 214, 0.45)',
  },
});
