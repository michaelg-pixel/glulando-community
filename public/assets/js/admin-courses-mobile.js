        // Cover button
        list.querySelectorAll('.gen-cover').forEach(function(b) {
            b.addEventListener('click', async function() {
                var url = await _generateCover(b.dataset.id, b);
                if (url) loadCourses();
            });
        });
        // Cover placeholder click
        list.querySelectorAll('.course-no-cover').forEach(function(d) {
            d.addEventListener('click', async function() {
                var url = await _generateCover(d.dataset.id, null);
                if (url) loadCourses();
            });
        });
        // Delete
        list.querySelectorAll('.del-course').forEach(function(b) {
            b.addEventListener('click', async function() {
                if (!confirm('Kurs wirklich löschen?')) return;
                await API.del('/admin/courses/' + b.dataset.id);
                Toast.success('Gelöscht!');
                loadCourses();
            });
        });