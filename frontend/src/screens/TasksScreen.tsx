import React, { useEffect, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { completeTask, createTask, deleteTask, fetchTasks } from '../store/slices/plannerSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatDay } from '../utils/date';

type Props = NativeStackScreenProps<RootStackParamList, 'Tasks'>;

const PRIORITY_COLORS: Record<string, string> = {
  low: colors.textSecondary,
  medium: '#60A5FA',
  high: colors.warning,
  critical: colors.danger,
};

const FILTERS = ['all', 'pending', 'in_progress', 'completed'];

export default function TasksScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { tasks } = useAppSelector((s) => s.planner);
  const [filter, setFilter] = useState('pending');
  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [dueDate, setDueDate] = useState('');
  const [category, setCategory] = useState('');
  const [priority, setPriority] = useState('medium');

  useEffect(() => {
    dispatch(fetchTasks({ status: filter }));
  }, [dispatch, filter]);

  const addTask = async () => {
    if (!title.trim()) {
      return;
    }
    await dispatch(
      createTask({
        title: title.trim(),
        due_date: dueDate.trim() || undefined,
        category: category.trim() || undefined,
        priority,
      }),
    );
    setTitle('');
    setDueDate('');
    setCategory('');
    setShowForm(false);
    dispatch(fetchTasks({ status: filter }));
  };

  const removeTask = (taskId: number, taskTitle: string) => {
    Alert.alert('Delete task?', taskTitle, [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: () => dispatch(deleteTask(taskId)) },
    ]);
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Tasks</Text>
        <View style={styles.headerSpacer} />
      </View>

      <View style={styles.filters}>
        {FILTERS.map((f) => (
          <Pressable
            key={f}
            onPress={() => setFilter(f)}
            style={[styles.filterChip, filter === f && styles.filterChipActive]}
          >
            <Text style={[styles.filterText, filter === f && styles.filterTextActive]}>{f.replace('_', ' ')}</Text>
          </Pressable>
        ))}
      </View>

      {tasks.length === 0 ? (
        <Text style={styles.empty}>No tasks here. Add one below ✨</Text>
      ) : (
        tasks.map((task) => (
          <View key={task.id} style={styles.taskRow}>
            <Pressable
              onPress={() => dispatch(completeTask(task.id))}
              style={[styles.checkbox, task.status === 'completed' && styles.checkboxOn]}
            >
              {task.status === 'completed' ? <Text style={styles.checkboxCheck}>✓</Text> : null}
            </Pressable>
            <View style={styles.taskBody}>
              <Text style={[styles.taskTitle, task.status === 'completed' && styles.taskDone]}>
                {task.title}
              </Text>
              <View style={styles.taskMeta}>
                {task.category ? <Text style={styles.metaText}>#{task.category}</Text> : null}
                {task.due_date ? <Text style={styles.metaText}>{formatDay(task.due_date)}</Text> : null}
                {task.assignee_name ? <Text style={styles.metaText}>→ {task.assignee_name}</Text> : null}
                {task.recurrence_rule ? <Text style={styles.metaText}>🔁</Text> : null}
              </View>
            </View>
            <View style={[styles.priorityDot, { backgroundColor: PRIORITY_COLORS[task.priority] ?? colors.textSecondary }]} />
            <Pressable onPress={() => removeTask(task.id, task.title)} hitSlop={8}>
              <Text style={styles.deleteText}>✕</Text>
            </Pressable>
          </View>
        ))
      )}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New task</Text>
          <AppTextInput value={title} onChangeText={setTitle} placeholder="Take out the bins…" />
          <View style={styles.formRow}>
            <AppTextInput value={dueDate} onChangeText={setDueDate} placeholder="Due (YYYY-MM-DD)" autoCapitalize="none" />
            <AppTextInput value={category} onChangeText={setCategory} placeholder="Category" />
          </View>
          <View style={styles.priorityRow}>
            {['low', 'medium', 'high', 'critical'].map((p) => (
              <Pressable
                key={p}
                onPress={() => setPriority(p)}
                style={[styles.priorityChip, priority === p && { borderColor: PRIORITY_COLORS[p], backgroundColor: `${PRIORITY_COLORS[p]}22` }]}
              >
                <Text style={styles.priorityText}>{p}</Text>
              </Pressable>
            ))}
          </View>
          <AppButton title="Add task" onPress={addTask} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New task" onPress={() => setShowForm(true)} variant="outline" />
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.sm,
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
  title: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    textAlign: 'center',
  },
  headerSpacer: {
    width: 40,
  },
  filters: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginVertical: spacing.md,
    flexWrap: 'wrap',
  },
  filterChip: {
    paddingHorizontal: spacing.md,
    paddingVertical: 6,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
  },
  filterChipActive: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  filterText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  filterTextActive: {
    color: colors.white,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginVertical: spacing.lg,
  },
  taskRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
    gap: spacing.sm,
  },
  checkbox: {
    width: 22,
    height: 22,
    borderRadius: 6,
    borderWidth: 2,
    borderColor: colors.accent,
    alignItems: 'center',
    justifyContent: 'center',
  },
  checkboxOn: {
    backgroundColor: colors.accent,
  },
  checkboxCheck: {
    color: colors.white,
    fontSize: 13,
    fontWeight: '800',
  },
  taskBody: {
    flex: 1,
  },
  taskTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  taskDone: {
    color: colors.textSecondary,
    textDecorationLine: 'line-through',
  },
  taskMeta: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: 2,
  },
  metaText: {
    color: colors.textSecondary,
    fontSize: 11,
  },
  priorityDot: {
    width: 10,
    height: 10,
    borderRadius: 5,
  },
  deleteText: {
    color: colors.textSecondary,
    fontSize: 13,
  },
  form: {
    marginTop: spacing.lg,
  },
  sectionLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginBottom: spacing.xs,
  },
  formRow: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  priorityRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginVertical: spacing.sm,
  },
  priorityChip: {
    flex: 1,
    paddingVertical: 8,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    alignItems: 'center',
  },
  priorityText: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
});
