/**
 * Set the value of ${NAME} and returns the ${CLASS_NAME} instance for chaining.
 * @param  ${TYPE_HINT}  $${PARAM_NAME}
 * @return  ${CLASS_NAME}
 * @since   2.0.0
 */
public function set${NAME}(#if (${SCALAR_TYPE_HINT})${SCALAR_TYPE_HINT} #else#end$${PARAM_NAME})#if(${RETURN_TYPE}): ${CLASS_NAME}#else#end
{
    $this->${FIELD_NAME} = $${PARAM_NAME};
    return $this;
}
