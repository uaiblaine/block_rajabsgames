# The block deletes the items of the running page's course.
s~\$coursecontext = \$context \? \$context->get_course_context\(false\) : false;~\$coursecontext = \$this->page->context->get_course_context(false) ?: context_course::instance(\$this->page->course->id);~;
