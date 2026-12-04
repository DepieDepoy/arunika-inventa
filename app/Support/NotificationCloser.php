<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Throwable;

/**
 * Menutup notifikasi lonceng yang sudah tidak perlu ditindaklanjuti, walau user
 * memprosesnya lewat menu (tanpa mengklik notifikasinya).
 *
 *  - close():    untuk SEMUA penerima (mis. mutasi sudah diterima admin lain) — tandai dibaca
 *                dan (opsional) ganti judul/pesannya.
 *  - markRead(): untuk satu user yang membuka halaman datanya.
 */
class NotificationCloser
{
    /**
     * @param  array<int, string>  $actions  aksi notifikasi yang ditutup (data.action)
     * @param  array|null  $title  NotificationText::make(...) pengganti judul
     * @param  array|null  $message  NotificationText::make(...) pengganti pesan
     */
    public static function close(string $type, string $key, int $id, array $actions, ?array $title = null, ?array $message = null): void
    {
        try {
            self::query($type, $key, $id)
                ->where(fn ($q) => collect($actions)->each(fn ($a) => $q->orWhere('data->action', $a)))
                ->get()
                ->each(function (DatabaseNotification $n) use ($title, $message) {
                    $data = (array) $n->data;

                    if ($title && $message) {
                        $data['title'] = NotificationText::render($title, NotificationText::DEFAULT_LOCALE);
                        $data['message'] = NotificationText::render($message, NotificationText::DEFAULT_LOCALE);
                        $data['i18n'] = ['title' => $title, 'message' => $message];
                        $data['closed'] = true;
                    }

                    $n->forceFill(['data' => $data, 'read_at' => $n->read_at ?? now()])->save();
                });
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function markRead(?User $user, string $type, string $key, int $id): void
    {
        if (!$user) {
            return;
        }

        try {
            self::query($type, $key, $id)
                ->where('notifiable_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected static function query(string $type, string $key, int $id)
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', User::class)
            ->where('data->type', $type)
            ->where('data->' . $key, $id);
    }
}
