# The form reads the block of the posted course.
s~\(int\)\$this->get_target_cm\(\)->course;~\$this->optional_param('courseid', 0, PARAM_INT);~;
