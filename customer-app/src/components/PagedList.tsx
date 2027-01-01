import React from 'react';
import { ActivityIndicator, FlatList, View } from 'react-native';
import { useApp, usePaged } from '../app';
import { Button, Empty, ErrorText, Loading } from '../ui';

/** Loading, empty and failed states around a list that fetches the next page on scroll. */
export default function PagedList<T>({ list, render, empty, head, columns = 1, keyOf }: {
  list: ReturnType<typeof usePaged<T>>; render: (item: T) => React.ReactElement; empty: React.ReactElement; head?: React.ReactElement; columns?: number; keyOf: (item: T) => string;
}) {
  const { t, message, colors } = useApp();
  return (
    <FlatList
      key={columns}
      numColumns={columns}
      data={list.items ?? []}
      keyExtractor={keyOf}
      renderItem={({ item }) => render(item)}
      columnWrapperStyle={columns > 1 ? { gap: 12 } : undefined}
      contentContainerStyle={{ padding: 12, gap: 12 }}
      keyboardShouldPersistTaps="handled"
      onEndReached={list.more}
      onEndReachedThreshold={0.6}
      onRefresh={list.refresh}
      refreshing={false}
      ListHeaderComponent={head}
      ListEmptyComponent={list.items ? empty : list.error ? <Empty icon="cloud-offline-outline" text={message(list.error)} action={t('app.retry')} onPress={list.reload} /> : <Loading />}
      ListFooterComponent={list.items?.length ? (
        <View>
          {list.loading ? <ActivityIndicator color={colors.primary} /> : null}
          {list.error ? (<><ErrorText>{message(list.error)}</ErrorText><Button outline title={t('app.retry')} onPress={list.reload} /></>) : null}
        </View>
      ) : null}
    />
  );
}

