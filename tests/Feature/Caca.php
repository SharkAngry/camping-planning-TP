<?php

use App\Enums\CourseChange;
use App\Enums\Room;
use App\Enums\Weekday;
use App\Models\Course;
use App\Models\Group;
use App\Models\User;
use App\Notifications\CourseScheduleNotification;
use Illuminate\Support\Facades\Notification;

test('un étudiant ne peut pas créer un cours', function () {
    $etudiant = User::factory()->create();
    $this->actingAs($etudiant)->post(route('courses.store'), [
        'title' => 'Cours de test',
        'room' => 'A101',
        'day_of_week' => 1,
        'starts_at' => '10:00',
        'ends_at' => '12:00',
        'group_id' => 1,
    ])->assertForbidden();
});
test('un professeur ne peut pas annuler le cours d\'un autre professeur', function () {
    $prof1 = User::factory()->create(['role' => 'professor']);
    $prof2 = User::factory()->create(['role' => 'professor']);
    $course = Course::factory()->create(['professor_id' => $prof1->id]);
    $this->actingAs($prof2)->delete(route('courses.destroy', $course))->assertForbidden();
    $this->assertModelExists($course);
});

test('un administrateur peut fermer une salle avec un motif et la voir dans la liste', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.rooms.close'), [
            'room' => Room::Salle01->value,
            'reason' => 'Travaux',
        ])
        ->assertRedirect(route('admin.rooms'));

    $this->actingAs($admin)
        ->get(route('admin.rooms'))
        ->assertOk()
        ->assertSee(Room::Salle01->value)
        ->assertSee('Travaux');
});

test('un administrateur peut rouvrir une salle fermée', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.rooms.close'), [
            'room' => Room::Salle01->value,
            'reason' => 'Panne',
        ]);

    $this->actingAs($admin)
        ->post(route('admin.rooms.reopen', Room::Salle01->value))
        ->assertRedirect(route('admin.rooms'));

    $this->actingAs($admin)
        ->get(route('admin.rooms'))
        ->assertOk()
        ->assertDontSee('Panne')
        ->assertSee('value="'.Room::Salle01->value.'"', false);
});

test('un motif est obligatoire pour fermer une salle', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.rooms.close'), [
            'room' => Room::Salle01->value,
        ])
        ->assertSessionHasErrors('reason');

    $this->assertDatabaseCount('closed_rooms', 0);
});

test('un professeur ne peut pas accéder à la gestion des salles', function () {
    $professor = User::factory()->professor()->create();

    $this->actingAs($professor)
        ->get(route('admin.rooms'))
        ->assertForbidden();
});

test('fermer une salle annule ses cours existants et notifie les étudiants', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $professor = User::factory()->professor()->create();
    $student = User::factory()->student()->create();
    $group = Group::factory()->create();
    $group->students()->attach($student);
    $courseInClosedRoom = Course::factory()->for($professor, 'professor')->for($group)->create([
        'room' => Room::Salle01->value,
    ]);
    $courseInAnotherRoom = Course::factory()->for($professor, 'professor')->for($group)->create([
        'room' => Room::Salle05->value,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.rooms.close'), [
            'room' => Room::Salle01->value,
            'reason' => 'Travaux',
        ])
        ->assertRedirect(route('admin.rooms'))
        ->assertSessionHas('status', 'Salle fermée et 1 cours annulé.');

    $this->assertModelMissing($courseInClosedRoom);
    $this->assertModelExists($courseInAnotherRoom);
    Notification::assertSentTo(
        $student,
        CourseScheduleNotification::class,
        fn (CourseScheduleNotification $notification): bool => $notification->change === CourseChange::Cancelled,
    );
});

test('un professeur ne peut pas programmer un cours dans une salle fermée', function () {
    $admin = User::factory()->admin()->create();
    $professor = User::factory()->professor()->create();
    $group = Group::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.rooms.close'), [
            'room' => Room::Salle01->value,
            'reason' => 'Inondation',
        ]);

    $this->actingAs($professor)
        ->get(route('courses.create'))
        ->assertOk()
        ->assertDontSee('value="'.Room::Salle01->value.'"', false);

    $this->actingAs($professor)
        ->post(route('courses.store'), [
            'title' => 'Cours de test',
            'room' => Room::Salle01->value,
            'day_of_week' => Weekday::Monday->value,
            'starts_at' => '10:00',
            'ends_at' => '12:00',
            'group_id' => $group->id,
        ])
        ->assertSessionHasErrors('room');

    $this->assertDatabaseCount('courses', 0);
});
