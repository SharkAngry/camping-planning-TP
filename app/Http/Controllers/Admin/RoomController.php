<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CourseChange;
use App\Enums\Room;
use App\Http\Controllers\Controller;
use App\Models\ClosedRoom;
use App\Models\Course;
use App\Notifications\CourseScheduleNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class RoomController extends Controller
{
    /**
     * List closed rooms and provide the available rooms that can be closed.
     */
    public function index(): View
    {
        $closedRooms = ClosedRoom::query()->orderBy('room')->get();
        $closedRoomNames = $closedRooms->pluck('room')->all();

        return view('admin.rooms.index', [
            'closedRooms' => $closedRooms,
            'availableRooms' => array_values(array_filter(
                Room::cases(),
                fn (Room $room): bool => ! in_array($room->value, $closedRoomNames, true),
            )),
        ]);
    }

    /**
     * Close a room and record the reason.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'room' => ['required', 'string', Rule::in(Room::values())],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'room.required' => 'Choisissez une salle.',
            'room.in' => 'Choisissez une salle valide.',
            'reason.required' => 'Indiquez le motif de fermeture.',
            'reason.max' => 'Le motif ne peut pas dépasser 255 caractères.',
        ]);

        $courses = DB::transaction(function () use ($validated) {
            ClosedRoom::query()->updateOrCreate(
                ['room' => $validated['room']],
                ['reason' => $validated['reason']],
            );

            $courses = Course::query()
                ->where('room', $validated['room'])
                ->with('professor', 'group.students')
                ->get();

            foreach ($courses as $course) {
                $course->delete();
            }

            return $courses;
        });

        $notificationsSent = true;

        foreach ($courses as $course) {
            $notificationsSent = $this->notifyStudents($course) && $notificationsSent;
        }

        if (! $notificationsSent) {
            return to_route('admin.rooms')->with(
                'warning',
                "Salle fermée et cours annulés, mais certains étudiants n'ont pas pu être notifiés par email.",
            );
        }

        $status = $courses->isEmpty()
            ? 'Salle fermée.'
            : trans_choice(
                '{1} Salle fermée et :count cours annulé.|[2,*] Salle fermée et :count cours annulés.',
                $courses->count(),
            );

        return to_route('admin.rooms')->with('status', $status);
    }

    /**
     * Reopen a closed room.
     */
    public function destroy(Room $room): RedirectResponse
    {
        ClosedRoom::query()->where('room', $room->value)->firstOrFail()->delete();

        return to_route('admin.rooms')->with('status', 'Salle rouverte.');
    }

    /**
     * Notify a course's students that the course was cancelled.
     */
    private function notifyStudents(Course $course): bool
    {
        try {
            Notification::send(
                $course->enrolledStudents(),
                new CourseScheduleNotification($course, CourseChange::Cancelled),
            );

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
